<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Services\LedgerAuditor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function auditAccount(Account $account, LedgerAuditor $auditor): JsonResponse
    {
        $report = $auditor->auditAccount($account);

        return response()->json($report);
    }

    public function auditLedger(Request $request, LedgerAuditor $auditor): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $report = $auditor->auditGlobalLedger($tenantId);

        return response()->json($report);
    }
}
