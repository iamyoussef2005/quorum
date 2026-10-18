<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Actions\CaptureHoldAction;
use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HoldController extends Controller
{
    public function store(Request $request, CreateHoldAction $createHoldAction): JsonResponse
    {
        $validated = $request->validate([
            'source_account_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'escrow_account_id' => ['required', 'uuid', 'different:source_account_id', $this->tenantAccountRule($request)],
            'amount' => ['required', 'integer', 'min:1'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $source = Account::findOrFail($validated['source_account_id']);
        $escrow = Account::findOrFail($validated['escrow_account_id']);
        $expiresAt = isset($validated['expires_in_days']) ? now()->addDays($validated['expires_in_days']) : null;
        $idempotencyKey = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');

        $hold = $createHoldAction->execute(
            sourceAccount: $source,
            escrowAccount: $escrow,
            amount: $validated['amount'],
            expiresAt: $expiresAt,
            description: $validated['description'] ?? null,
            idempotencyKey: $idempotencyKey
        );

        return response()->json([
            'message' => 'Funds pre-authorized and placed on hold.',
            'hold' => $hold,
        ], 201);
    }

    public function show(Hold $hold): JsonResponse
    {
        return response()->json($hold->load(['account', 'escrowAccount', 'journal', 'captureJournal', 'voidJournal']));
    }

    public function capture(Hold $hold, Request $request, CaptureHoldAction $captureAction): JsonResponse
    {
        $validated = $request->validate([
            'destination_account_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'amount' => ['nullable', 'integer', 'min:1'],
        ]);

        $destination = Account::findOrFail($validated['destination_account_id']);
        $capturedHold = $captureAction->execute($hold, $destination, $validated['amount'] ?? null);

        return response()->json([
            'message' => 'Hold captured successfully.',
            'hold' => $capturedHold,
        ]);
    }

    public function void(Hold $hold, Request $request, VoidHoldAction $voidAction): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $voidedHold = $voidAction->execute($hold, $validated['reason'] ?? null);

        return response()->json([
            'message' => 'Hold released and funds returned to account.',
            'hold' => $voidedHold,
        ]);
    }
}
