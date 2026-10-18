<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransferController extends Controller
{
    public function store(
        Request $request,
        TransferFundsAction $transferAction
    ): JsonResponse {
        $tenantId = $request->attributes->get('tenant_id');

        $validated = $request->validate([
            'source_account_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'destination_account_id' => ['required', 'uuid', 'different:source_account_id', $this->tenantAccountRule($request)],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'description' => ['nullable', 'string', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ]);

        $idempotencyKey = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');

        $data = new TransferData(
            tenantId: $tenantId,
            sourceAccountId: $validated['source_account_id'],
            destinationAccountId: $validated['destination_account_id'],
            amount: $validated['amount'],
            currency: strtoupper($validated['currency']),
            description: $validated['description'] ?? null,
            idempotencyKey: $idempotencyKey,
            metadata: $validated['metadata'] ?? []
        );

        $journal = $transferAction->execute($data);

        return response()->json([
            'message' => 'Transfer executed successfully.',
            'journal' => $journal,
        ], 201);
    }
}
