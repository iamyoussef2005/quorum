<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Services\FraudDetector;
use Illuminate\Support\Facades\DB;

class TransferFundsAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction,
        protected FraudDetector $fraudDetector
    ) {}

    public function execute(TransferData $data): Journal
    {
        return DB::transaction(function () use ($data) {
            Account::whereIn('id', [$data->sourceAccountId, $data->destinationAccountId])->orderBy('id')->lockForUpdate()->get();
            $this->fraudDetector->inspect($data->sourceAccountId, $data->destinationAccountId, $data->amount, $data->metadata);
            $sourceAccount = Account::findOrFail($data->sourceAccountId);
            $destinationAccount = Account::findOrFail($data->destinationAccountId);

            // Determine directions for double entry
            // If source is ASSET (e.g. customer wallet): credit decreases it.
            // If destination is ASSET: debit increases it.
            // If liability (e.g. bank deposit liability to customer): debit decreases liability, credit increases liability.
            $sourceDirection = $sourceAccount->type->increasesWithDebit()
                ? EntryDirection::CREDIT
                : EntryDirection::DEBIT;

            $destinationDirection = $destinationAccount->type->increasesWithDebit()
                ? EntryDirection::DEBIT
                : EntryDirection::CREDIT;

            $journalData = new JournalData(
                tenantId: $data->tenantId ?? $sourceAccount->tenant_id,
                type: JournalType::TRANSFER,
                currency: $data->currency,
                entries: [
                    new EntryData(
                        accountId: $sourceAccount->id,
                        amount: $data->amount,
                        direction: $sourceDirection,
                        metadata: ['role' => 'source']
                    ),
                    new EntryData(
                        accountId: $destinationAccount->id,
                        amount: $data->amount,
                        direction: $destinationDirection,
                        metadata: ['role' => 'destination']
                    ),
                ],
                description: $data->description ?? "Transfer from {$sourceAccount->account_number} to {$destinationAccount->account_number}",
                idempotencyKey: $data->idempotencyKey,
                metadata: $data->metadata
            );

            return $this->createJournalAction->execute($journalData);
        });
    }
}
