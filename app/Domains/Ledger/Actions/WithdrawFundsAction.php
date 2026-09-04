<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Journal;

class WithdrawFundsAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction
    ) {}

    public function execute(
        Account $sourceAccount,
        Account $clearingAccount,
        int $amount,
        ?string $idempotencyKey = null,
        ?string $description = null,
        array $metadata = []
    ): Journal {
        $sourceDirection = $sourceAccount->type->increasesWithDebit()
            ? \App\Domains\Ledger\Enums\EntryDirection::CREDIT
            : \App\Domains\Ledger\Enums\EntryDirection::DEBIT;

        $clearingDirection = $clearingAccount->type->increasesWithDebit()
            ? \App\Domains\Ledger\Enums\EntryDirection::DEBIT
            : \App\Domains\Ledger\Enums\EntryDirection::CREDIT;

        $journalData = new JournalData(
            tenantId: $sourceAccount->tenant_id,
            type: JournalType::WITHDRAWAL,
            currency: $sourceAccount->currency,
            entries: [
                new EntryData($sourceAccount->id, $amount, $sourceDirection, ['role' => 'source']),
                new EntryData($clearingAccount->id, $amount, $clearingDirection, ['role' => 'clearing']),
            ],
            description: $description ?? "Withdrawal from {$sourceAccount->account_number}",
            idempotencyKey: $idempotencyKey,
            metadata: $metadata
        );

        return $this->createJournalAction->execute($journalData);
    }
}
