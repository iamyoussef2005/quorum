<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Actions\ExchangeCurrencyAction;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExchangeRateController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ExchangeRate::all());
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(data_get($request->attributes->get('tenant')->settings, 'manage_exchange_rates') === true, 403);

        $validated = $request->validate([
            'base_currency' => ['required', 'string', 'size:3'],
            'target_currency' => ['required', 'string', 'size:3', 'different:base_currency'],
            'rate' => ['required', 'numeric', 'min:0.000001'],
            'fee_percentage' => ['nullable', 'numeric', 'min:0', 'max:10'],
        ]);

        $exchangeRate = ExchangeRate::updateOrCreate(
            [
                'base_currency' => strtoupper($validated['base_currency']),
                'target_currency' => strtoupper($validated['target_currency']),
            ],
            [
                'rate' => $validated['rate'],
                'fee_percentage' => $validated['fee_percentage'] ?? 0.50,
                'is_active' => true,
                'last_updated_at' => now(),
            ]
        );

        return response()->json($exchangeRate, 201);
    }

    public function exchange(Request $request, ExchangeCurrencyAction $exchangeAction): JsonResponse
    {
        $validated = $request->validate([
            'source_account_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'destination_account_id' => ['required', 'uuid', 'different:source_account_id', $this->tenantAccountRule($request)],
            'clearing_source_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'clearing_target_id' => ['required', 'uuid', $this->tenantAccountRule($request)],
            'fee_account_id' => ['nullable', 'uuid', $this->tenantAccountRule($request)],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $source = Account::findOrFail($validated['source_account_id']);
        $destination = Account::findOrFail($validated['destination_account_id']);
        $clearingSource = Account::findOrFail($validated['clearing_source_id']);
        $clearingTarget = Account::findOrFail($validated['clearing_target_id']);
        $revenue = isset($validated['fee_account_id']) ? Account::find($validated['fee_account_id']) : null;
        $idempotencyKey = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');

        $result = $exchangeAction->execute(
            sourceAccount: $source,
            destinationAccount: $destination,
            clearingSourceAccount: $clearingSource,
            clearingTargetAccount: $clearingTarget,
            feeAccount: $revenue,
            sourceAmount: $validated['amount'],
            idempotencyKey: $idempotencyKey,
            description: $validated['description'] ?? null
        );

        return response()->json([
            'message' => 'Cross-currency exchange completed successfully.',
            'conversion' => $result['conversion_details'],
            'source_journal' => $result['source_journal'],
            'target_journal' => $result['target_journal'],
        ], 201);
    }
}
