<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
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
        ?Account $revenueAccount,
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

        return DB::transaction(function () use (
            $sourceAccount,
            $destinationAccount,
            $clearingSourceAccount,
            $clearingTargetAccount,
            $revenueAccount,
            $sourceAmount,
            $conversion,
            $fromCurrency,
            $toCurrency,
            $idempotencyKey,
            $description
        ) {
            // Leg 1: Source Currency Journal (USD)
            // Alice Account is Credited (funds deducted), Clearing Source is Debited (funds absorbed)
            $sourceJournal = $this->createJournalAction->execute(new JournalData(
                tenantId: $sourceAccount->tenant_id,
                type: JournalType::TRANSFER,
                currency: $fromCurrency,
                entries: [
                    new EntryData($sourceAccount->id, $sourceAmount, EntryDirection::CREDIT, ['role' => 'fx_source']),
                    new EntryData($clearingSourceAccount->id, $sourceAmount, EntryDirection::DEBIT, ['role' => 'fx_clearing_source']),
                ],
                description: $description ?? "FX Out: {$sourceAmount} {$fromCurrency} -> {$conversion['target_amount']} {$toCurrency}",
                idempotencyKey: $idempotencyKey ? "{$idempotencyKey}-src" : null,
                metadata: ['fx_rate' => $conversion['rate'], 'fx_fee' => $conversion['fee_amount']]
            ));

            // Optional Fee Journal: Debit Clearing Asset, Credit Platform Revenue
            if ($conversion['fee_amount'] > 0 && $revenueAccount) {
                $this->createJournalAction->execute(new JournalData(
                    tenantId: $sourceAccount->tenant_id,
                    type: JournalType::FEE,
                    currency: $fromCurrency,
                    entries: [
                        new EntryData($clearingSourceAccount->id, $conversion['fee_amount'], EntryDirection::DEBIT, ['role' => 'fx_fee_clearing']),
                        new EntryData($revenueAccount->id, $conversion['fee_amount'], EntryDirection::CREDIT, ['role' => 'fx_fee_revenue']),
                    ],
                    description: "Platform FX conversion fee"
                ));
            }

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
                idempotencyKey: $idempotencyKey ? "{$idempotencyKey}-dst" : null,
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
