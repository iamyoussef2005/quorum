<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Models\Account;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepositController extends Controller
{
    public function store(Request $request, DepositFundsAction $depositAction): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'clearing_account_id' => ['required', 'uuid', 'different:account_id', $this->tenantAccountRule($request)],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ]);

        $account = Account::findOrFail($validated['account_id']);
        $clearingAccount = Account::findOrFail($validated['clearing_account_id']);
        $idempotencyKey = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');

        $journal = $depositAction->execute(
            destinationAccount: $account,
            clearingAccount: $clearingAccount,
            amount: $validated['amount'],
            idempotencyKey: $idempotencyKey,
            description: $validated['description'] ?? null,
            metadata: $validated['metadata'] ?? []
        );

        return response()->json([
            'message' => 'Deposit executed successfully.',
            'journal' => $journal,
        ], 201);
    }
}
