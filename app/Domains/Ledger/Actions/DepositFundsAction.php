<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Journal;

class DepositFundsAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction
    ) {}

    public function execute(
        Account $destinationAccount,
        Account $clearingAccount,
        int $amount,
        ?string $idempotencyKey = null,
        ?string $description = null,
        array $metadata = []
    ): Journal {
        $destinationDirection = $destinationAccount->type->increasesWithDebit()
            ? \App\Domains\Ledger\Enums\EntryDirection::DEBIT
            : \App\Domains\Ledger\Enums\EntryDirection::CREDIT;

        $clearingDirection = $clearingAccount->type->increasesWithDebit()
            ? \App\Domains\Ledger\Enums\EntryDirection::CREDIT
            : \App\Domains\Ledger\Enums\EntryDirection::DEBIT;

        $journalData = new JournalData(
            tenantId: $destinationAccount->tenant_id,
            type: JournalType::DEPOSIT,
            currency: $destinationAccount->currency,
            entries: [
                new EntryData($destinationAccount->id, $amount, $destinationDirection, ['role' => 'destination']),
                new EntryData($clearingAccount->id, $amount, $clearingDirection, ['role' => 'clearing']),
            ],
            description: $description ?? "Deposit to {$destinationAccount->account_number}",
            idempotencyKey: $idempotencyKey,
            metadata: $metadata
        );

        return $this->createJournalAction->execute($journalData);
    }
}
