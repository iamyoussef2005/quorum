<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Journal;
use Illuminate\Support\Facades\DB;

class LedgerAuditor
{
    /**
     * Verifies the mathematical integrity of an individual account.
     */
    public function auditAccount(Account $account): array
    {
        $actualBalance = $account->calculateActualBalance();
        $cachedBalance = $account->cached_balance;
        $isBalanced = ($actualBalance === $cachedBalance);

        return [
            'account_id' => $account->id,
            'account_number' => $account->account_number,
            'cached_balance' => $cachedBalance,
            'actual_ledger_balance' => $actualBalance,
            'discrepancy' => $cachedBalance - $actualBalance,
            'is_healthy' => $isBalanced,
            'audited_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Conducts a full ledger audit across all journals to guarantee the double-entry rule:
     * Total Debits == Total Credits across the entire system.
     */
    public function auditGlobalLedger(?string $tenantId = null): array
    {
        $query = Journal::query();

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $totalJournals = $query->count();

        // Find unbalanced journals if any exist
        $unbalanced = DB::table('ledger_entries')
            ->join('journals', 'ledger_entries.journal_id', '=', 'journals.id')
            ->when($tenantId, fn ($q) => $q->where('journals.tenant_id', $tenantId))
            ->select(
                'journals.id as journal_id',
                'journals.reference_id',
                DB::raw("SUM(CASE WHEN ledger_entries.direction = 'debit' THEN ledger_entries.amount ELSE 0 END) as total_debits"),
                DB::raw("SUM(CASE WHEN ledger_entries.direction = 'credit' THEN ledger_entries.amount ELSE 0 END) as total_credits")
            )
            ->groupBy('journals.id', 'journals.reference_id')
            ->havingRaw('total_debits <> total_credits')
            ->get();

        $isHealthy = $unbalanced->isEmpty();

        return [
            'tenant_id' => $tenantId ?? 'all',
            'total_journals_audited' => $totalJournals,
            'is_healthy' => $isHealthy,
            'unbalanced_count' => $unbalanced->count(),
            'violations' => $unbalanced->toArray(),
            'audited_at' => now()->toIso8601String(),
        ];
    }
}
