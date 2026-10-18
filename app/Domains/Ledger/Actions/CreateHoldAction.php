<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\EntryDirection;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CreateHoldAction
{
    public function __construct(
        protected CreateJournalAction $createJournalAction
    ) {}

    public function execute(
        Account $sourceAccount,
        Account $escrowAccount,
        int $amount,
        ?Carbon $expiresAt = null,
        ?string $description = null,
        ?string $idempotencyKey = null,
        array $metadata = []
    ): Hold {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Hold amount must be strictly greater than zero.');
        }

        if (strtoupper($sourceAccount->currency) !== strtoupper($escrowAccount->currency)) {
            throw new \InvalidArgumentException('Source account and Escrow account must have identical currencies.');
        }

        if ($sourceAccount->id === $escrowAccount->id) {
            throw new \InvalidArgumentException('Source and escrow accounts must be different.');
        }
        if (! $sourceAccount->type->increasesWithDebit() || ! $escrowAccount->type->increasesWithDebit()) {
            throw new \InvalidArgumentException('Holds require debit-normal accounts.');
        }
        if ($expiresAt !== null && ! $expiresAt->isFuture()) {
            throw new \InvalidArgumentException('Hold expiry must be in the future.');
        }

        return DB::transaction(function () use ($sourceAccount, $escrowAccount, $amount, $expiresAt, $description, $idempotencyKey, $metadata) {
            $journalData = new JournalData(
                tenantId: $sourceAccount->tenant_id,
                type: JournalType::TRANSFER,
                currency: $sourceAccount->currency,
                entries: [
                    new EntryData($sourceAccount->id, $amount, EntryDirection::CREDIT, ['role' => 'hold_source']),
                    new EntryData($escrowAccount->id, $amount, EntryDirection::DEBIT, ['role' => 'hold_escrow']),
                ],
                description: $description ?? "Pre-authorization hold for {$sourceAccount->account_number}",
                idempotencyKey: $idempotencyKey,
                metadata: $metadata
            );

            $journal = $this->createJournalAction->execute($journalData);

            return Hold::create([
                'tenant_id' => $sourceAccount->tenant_id,
                'account_id' => $sourceAccount->id,
                'escrow_account_id' => $escrowAccount->id,
                'journal_id' => $journal->id,
                'amount' => $amount,
                'currency' => strtoupper($sourceAccount->currency),
                'status' => 'active',
                'expires_at' => $expiresAt ?? now()->addDays(7),
                'description' => $description,
                'metadata' => $metadata,
            ]);
        });
    }
}
