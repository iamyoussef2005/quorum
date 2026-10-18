<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Models\LedgerEntry;
use App\Domains\Ledger\Models\WebhookDelivery;
use App\Domains\Ledger\Services\LedgerAuditor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MetricsController extends Controller
{
    public function index(Request $request, LedgerAuditor $auditor): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $totalJournals = Journal::where('tenant_id', $tenantId)->count();
        $volumeByCurrency = Journal::where('tenant_id', $tenantId)->selectRaw('currency, SUM(amount) as amount_minor')->groupBy('currency')->pluck('amount_minor', 'currency');
        $totalAccounts = Account::where('tenant_id', $tenantId)->where('status', 'active')->count();
        $activeHolds = Hold::where('tenant_id', $tenantId)->where('status', 'active')->where('expires_at', '>', now())->count();
        $pendingWebhooks = WebhookDelivery::where('tenant_id', $tenantId)->where('status', 'pending')->count();
        $audit = $auditor->auditGlobalLedger($tenantId);

        return response()->json([
            'system' => [
                'name' => 'ApexLedger Core',
                'version' => '1.2.0-enterprise',
                'status' => 'operational',
                'timestamp' => now()->toIso8601String(),
            ],
            'financial_metrics' => [
                'journal_volume_by_currency_minor' => $volumeByCurrency,
                'total_journals_committed' => $totalJournals,
                'total_ledger_entries' => LedgerEntry::whereHas('journal', fn ($q) => $q->where('tenant_id', $tenantId))->count(),
                'active_accounts' => $totalAccounts,
                'active_escrow_holds' => $activeHolds,
                'held_volume_by_currency_minor' => Hold::where('tenant_id', $tenantId)->where('status', 'active')->selectRaw('currency, SUM(amount) as amount_minor')->groupBy('currency')->pluck('amount_minor', 'currency'),
            ],
            'observability' => [
                'pending_webhooks' => $pendingWebhooks,
                'failed_webhooks' => WebhookDelivery::where('tenant_id', $tenantId)->where('status', 'failed')->count(),
                'double_entry_audit_healthy' => $audit['is_healthy'],
                'unbalanced_journals_count' => $audit['unbalanced_count'],
            ],
        ]);
    }
}
