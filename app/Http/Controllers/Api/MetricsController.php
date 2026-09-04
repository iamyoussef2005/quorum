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
use Illuminate\Support\Facades\DB;

class MetricsController extends Controller
{
    public function index(LedgerAuditor $auditor): JsonResponse
    {
        $totalJournals = Journal::count();
        $totalVolume = (int) Journal::sum('amount');
        $totalAccounts = Account::count();
        $activeHolds = Hold::where('status', 'active')->count();
        $heldVolume = (int) Hold::where('status', 'active')->sum('amount');
        $pendingWebhooks = WebhookDelivery::where('status', 'pending')->count();
        $audit = $auditor->auditGlobalLedger();

        return response()->json([
            'system' => [
                'name' => 'ApexLedger Core',
                'version' => '1.2.0-enterprise',
                'status' => 'operational',
                'timestamp' => now()->toIso8601String(),
            ],
            'financial_metrics' => [
                'total_volume_processed_cents' => $totalVolume,
                'total_volume_processed_usd' => round($totalVolume / 100, 2),
                'total_journals_committed' => $totalJournals,
                'total_ledger_entries' => LedgerEntry::count(),
                'active_accounts' => $totalAccounts,
                'active_escrow_holds' => $activeHolds,
                'total_held_volume_cents' => $heldVolume,
            ],
            'observability' => [
                'pending_webhooks' => $pendingWebhooks,
                'failed_webhooks' => WebhookDelivery::where('status', 'failed')->count(),
                'double_entry_audit_healthy' => $audit['is_healthy'],
                'unbalanced_journals_count' => $audit['unbalanced_count'],
            ],
        ]);
    }
}
