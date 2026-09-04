<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Services\LedgerAuditor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;

class AccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');

        $accounts = Account::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->when($request->currency, fn ($q, $cur) => $q->where('currency', strtoupper($cur)))
            ->when($request->type, fn ($q, $type) => $q->where('type', $type))
            ->paginate($request->integer('per_page', 25));

        return response()->json($accounts);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3'],
            'type' => ['required', new Enum(AccountType::class)],
            'allow_overdraft' => ['boolean'],
            'overdraft_limit' => ['integer', 'min:0'],
            'metadata' => ['nullable', 'array'],
        ]);

        $account = Account::create([
            'tenant_id' => $tenantId,
            'account_number' => 'ACC-' . strtoupper(Str::random(10)),
            'name' => $validated['name'],
            'currency' => strtoupper($validated['currency']),
            'type' => $validated['type'],
            'status' => AccountStatus::ACTIVE,
            'cached_balance' => 0,
            'allow_overdraft' => $validated['allow_overdraft'] ?? false,
            'overdraft_limit' => $validated['overdraft_limit'] ?? 0,
            'metadata' => $validated['metadata'] ?? null,
        ]);

        return response()->json($account, 201);
    }

    public function show(Account $account, LedgerAuditor $auditor): JsonResponse
    {
        $audit = $auditor->auditAccount($account);

        return response()->json([
            'account' => $account,
            'audit' => $audit,
        ]);
    }

    public function statement(Account $account, Request $request): JsonResponse
    {
        $entries = $account->entries()
            ->with('journal:id,reference_id,type,created_at')
            ->orderBy('created_at', 'desc')
            ->paginate($request->integer('per_page', 50));

        return response()->json($entries);
    }
}
