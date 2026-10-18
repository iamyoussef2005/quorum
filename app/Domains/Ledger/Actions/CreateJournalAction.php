<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Actions;

use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\JournalStatus;
use App\Domains\Ledger\Events\AccountBalanceUpdatedEvent;
use App\Domains\Ledger\Events\JournalCommittedEvent;
use App\Domains\Ledger\Exceptions\AccountFrozenException;
use App\Domains\Ledger\Exceptions\CurrencyMismatchException;
use App\Domains\Ledger\Exceptions\InsufficientFundsException;
use App\Domains\Ledger\Exceptions\TenantMismatchException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\AuditLog;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateJournalAction
{
    /**
     * Atomically commits a double-entry journal transaction with deadlock prevention
     * and strict balance validation.
     */
    public function execute(JournalData $data): Journal
    {
        return DB::transaction(function () use ($data) {
            // 1. Gather all unique account IDs involved
            $accountIds = array_values(array_unique(
                array_map(fn ($entry) => $entry->accountId, $data->entries)
            ));

            // CRITICAL CONCURRENCY OPTIMIZATION:
            // Sort account IDs deterministically in ascending order before locking.
            // This prevents circular lock wait deadlocks when concurrent transactions
            // access the same set of accounts in reverse order.
            sort($accountIds);

            // 2. Lock accounts for update in deterministic order
            /** @var array<string, Account> $lockedAccounts */
            $lockedAccounts = Account::query()
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
                ->all();

            // Verify all accounts exist
            foreach ($accountIds as $accountId) {
                if (! isset($lockedAccounts[$accountId])) {
                    throw new \InvalidArgumentException("Account [{$accountId}] was not found.");
                }
            }

            // 3. Pre-validate account statuses and currencies
            foreach ($lockedAccounts as $account) {
                if ($account->tenant_id !== $data->tenantId) {
                    throw new TenantMismatchException;
                }

                if (! $account->status->canTransact()) {
                    throw new AccountFrozenException($account->id, $account->status->value);
                }

                if (strtoupper($account->currency) !== strtoupper($data->currency)) {
                    throw new CurrencyMismatchException($account->currency, $data->currency, $account->id);
                }
            }

            // 4. Calculate new balances and check overdraft constraints
            $projectedBalances = [];
            foreach ($lockedAccounts as $id => $account) {
                $projectedBalances[$id] = $account->cached_balance;
            }

            foreach ($data->entries as $entry) {
                $account = $lockedAccounts[$entry->accountId];
                $increasesWithDebit = $account->type->increasesWithDebit();

                if ($entry->direction->isDebit()) {
                    $delta = $increasesWithDebit ? $entry->amount : -$entry->amount;
                } else {
                    $delta = $increasesWithDebit ? -$entry->amount : $entry->amount;
                }

                $projectedBalances[$entry->accountId] += $delta;

                // Check overdraft rule if balance would go negative
                $minAllowed = $account->allow_overdraft ? -$account->overdraft_limit : 0;
                if ($projectedBalances[$entry->accountId] < $minAllowed) {
                    throw new InsufficientFundsException(
                        $account->id,
                        $account->cached_balance,
                        $entry->amount,
                        $account->overdraft_limit
                    );
                }
            }

            // 5. Persist the Journal record
            $referenceId = $data->referenceId ?? ('TXN-'.strtoupper(Str::random(12)));
            $journal = Journal::create([
                'tenant_id' => $data->tenantId,
                'reference_id' => $referenceId,
                'idempotency_key' => $data->idempotencyKey,
                'type' => $data->type,
                'status' => JournalStatus::COMMITTED,
                'currency' => strtoupper($data->currency),
                'amount' => $data->totalAmount(),
                'description' => $data->description,
                'metadata' => $data->metadata,
            ]);

            // 6. Write Ledger entries and update cached balances
            $runningCalculations = [];
            foreach ($lockedAccounts as $id => $account) {
                $runningCalculations[$id] = $account->cached_balance;
            }

            $now = now();
            foreach ($data->entries as $entry) {
                $account = $lockedAccounts[$entry->accountId];
                $increasesWithDebit = $account->type->increasesWithDebit();

                if ($entry->direction->isDebit()) {
                    $delta = $increasesWithDebit ? $entry->amount : -$entry->amount;
                } else {
                    $delta = $increasesWithDebit ? -$entry->amount : $entry->amount;
                }

                $runningCalculations[$entry->accountId] += $delta;

                LedgerEntry::create([
                    'journal_id' => $journal->id,
                    'account_id' => $account->id,
                    'amount' => $entry->amount,
                    'direction' => $entry->direction,
                    'running_balance' => $runningCalculations[$entry->accountId],
                    'metadata' => $entry->metadata,
                    'created_at' => $now,
                ]);
            }

            // Commit balance changes to accounts
            foreach ($lockedAccounts as $id => $account) {
                $oldBalance = $account->cached_balance;
                $newBalance = $projectedBalances[$id];

                $account->update([
                    'cached_balance' => $newBalance,
                    'version' => $account->version + 1,
                ]);

                // Dispatch real-time balance update
                DB::afterCommit(fn () => event(new AccountBalanceUpdatedEvent(
                    $account,
                    $oldBalance,
                    $newBalance,
                    $data->description ?? 'Journal transaction '.$journal->reference_id
                )));
            }

            // 7. Write immutable audit log
            AuditLog::create([
                'tenant_id' => $data->tenantId,
                'event' => 'journal.committed',
                'auditable_type' => Journal::class,
                'auditable_id' => $journal->id,
                'actor_id' => request()->header('X-Actor-ID', 'system'),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'payload' => [
                    'reference_id' => $journal->reference_id,
                    'amount' => $journal->amount,
                    'currency' => $journal->currency,
                    'type' => $journal->type->value,
                    'accounts_affected' => array_keys($lockedAccounts),
                ],
                'created_at' => $now,
            ]);

            // Dispatch domain event
            DB::afterCommit(fn () => event(new JournalCommittedEvent($journal)));

            return $journal->load('entries');
        });
    }
}
