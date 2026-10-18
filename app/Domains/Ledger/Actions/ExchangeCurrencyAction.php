<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\TenantMismatchException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use Illuminate\Support\Facades\DB;

class ExchangeCurrencyAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction
    ) {}

    /**
     * Executes cross-currency exchange and transfer using dual balanced double-entry journals.
     */
    public function execute(
        Account $sourceAccount,
        Account $destinationAccount,
        Account $clearingSourceAccount,
        Account $clearingTargetAccount,
        ?Account $feeAccount,
        int $sourceAmount,
        ?string $idempotencyKey = null,
        ?string $description = null
    ): array {
        $fromCurrency = strtoupper($sourceAccount->currency);
        $toCurrency = strtoupper($destinationAccount->currency);

        if ($fromCurrency === $toCurrency) {
            throw new \InvalidArgumentException('Source and destination accounts must have different currencies for FX exchange.');
        }

        $conversion = ExchangeRate::convert($fromCurrency, $toCurrency, $sourceAmount);

        $accounts = array_filter([$sourceAccount, $destinationAccount, $clearingSourceAccount, $clearingTargetAccount, $feeAccount]);
        if (count(array_unique(array_map(fn ($a) => $a->id, $accounts))) !== count($accounts)) {
            throw new \InvalidArgumentException('FX roles require distinct accounts.');
        }
        foreach ($accounts as $account) {
            if ($account->tenant_id !== $sourceAccount->tenant_id) {
                throw new TenantMismatchException;
            }
            if ($account->type !== AccountType::ASSET) {
                throw new \InvalidArgumentException('FX settlement requires asset accounts, including the fee wallet.');
            }
        }
        if ($conversion['fee_amount'] > 0 && ! $feeAccount) {
            throw new \InvalidArgumentException('A fee wallet is required when the exchange rate charges a fee.');
        }
        if ($clearingSourceAccount->currency !== $sourceAccount->currency
            || $clearingTargetAccount->currency !== $destinationAccount->currency
            || ($feeAccount && $feeAccount->currency !== $sourceAccount->currency)) {
            throw new \InvalidArgumentException('FX clearing and fee wallets must match the currency of their leg.');
        }

        return DB::transaction(function () use (
            $sourceAccount,
            $destinationAccount,
            $clearingSourceAccount,
            $clearingTargetAccount,
            $feeAccount,
            $sourceAmount,
            $conversion,
            $fromCurrency,
            $toCurrency,
            $idempotencyKey,
            $description
        ) {
            Account::whereIn('id', array_map(fn ($a) => $a->id, array_filter([
                $sourceAccount, $destinationAccount, $clearingSourceAccount, $clearingTargetAccount, $feeAccount,
            ])))->orderBy('id')->lockForUpdate()->get();

            $sourceEntries = [
                new EntryData($sourceAccount->id, $sourceAmount, EntryDirection::CREDIT, ['role' => 'fx_source']),
                new EntryData($clearingSourceAccount->id, $conversion['net_base_amount'], EntryDirection::DEBIT, ['role' => 'fx_clearing_source']),
            ];
            if ($conversion['fee_amount'] > 0) {
                $sourceEntries[] = new EntryData($feeAccount->id, $conversion['fee_amount'], EntryDirection::DEBIT, ['role' => 'fx_fee_wallet']);
            }
            // Leg 1: Source Currency Journal (USD)
            // Alice Account is Credited (funds deducted), Clearing Source is Debited (funds absorbed)
            $sourceJournal = $this->createJournalAction->execute(new JournalData(
                tenantId: $sourceAccount->tenant_id,
                type: JournalType::TRANSFER,
                currency: $fromCurrency,
                entries: $sourceEntries,
                description: $description ?? "FX Out: {$sourceAmount} {$fromCurrency} -> {$conversion['target_amount']} {$toCurrency}",
                idempotencyKey: $idempotencyKey ? hash('sha256', $idempotencyKey).'-src' : null,
                metadata: ['fx_rate' => $conversion['rate'], 'fx_fee' => $conversion['fee_amount']]
            ));

            // Leg 2: Destination Currency Journal (EUR)
            // Clearing Target is Credited (funds disbursed), Destination Account is Debited (funds received)
            $targetJournal = $this->createJournalAction->execute(new JournalData(
                tenantId: $destinationAccount->tenant_id,
                type: JournalType::TRANSFER,
                currency: $toCurrency,
                entries: [
                    new EntryData($clearingTargetAccount->id, $conversion['target_amount'], EntryDirection::CREDIT, ['role' => 'fx_clearing_target']),
                    new EntryData($destinationAccount->id, $conversion['target_amount'], EntryDirection::DEBIT, ['role' => 'fx_destination']),
                ],
                description: $description ?? "FX In: {$conversion['target_amount']} {$toCurrency} (Rate: {$conversion['rate']})",
                idempotencyKey: $idempotencyKey ? hash('sha256', $idempotencyKey).'-dst' : null,
                metadata: ['linked_journal' => $sourceJournal->id]
            ));

            return [
                'source_journal' => $sourceJournal,
                'target_journal' => $targetJournal,
                'conversion_details' => $conversion,
            ];
        });
    }
}
