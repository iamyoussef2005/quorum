<?php

use App\Domains\Ledger\Actions\CaptureHoldAction;
use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\Hold;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Models\LedgerEntry;
use App\Domains\Ledger\Services\FraudDetector;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (LedgerAuditor $auditor) {
    $accounts = Account::orderBy('created_at', 'asc')->get();
    $journals = Journal::with('entries.account')->latest()->take(10)->get();
    $holds = Hold::with(['account', 'escrowAccount'])->latest()->take(10)->get();
    $exchangeRates = ExchangeRate::where('is_active', true)->get();
    $audit = $auditor->auditGlobalLedger();

    return view('welcome', [
        'accounts' => $accounts,
        'journals' => $journals,
        'holds' => $holds,
        'exchangeRates' => $exchangeRates,
        'audit' => $audit,
        'totalTransactions' => Journal::count(),
        'totalEntries' => LedgerEntry::count(),
        'activeHoldsCount' => Hold::where('status', 'active')->count(),
    ]);
});

Route::post('/web/quick-transfer', function (
    Request $request,
    TransferFundsAction $transferAction,
    FraudDetector $fraudDetector
) {
    $validated = $request->validate([
        'source_id' => 'required|uuid|exists:accounts,id',
        'destination_id' => 'required|uuid|different:source_id|exists:accounts,id',
        'amount_dollars' => 'required|numeric|min:1',
    ]);

    $amountCents = (int) round($validated['amount_dollars'] * 100);
    $source = Account::findOrFail($validated['source_id']);
    $dest = Account::findOrFail($validated['destination_id']);

    try {
        // Fraud Check
        $fraudDetector->inspect($source->id, $dest->id, $amountCents);

        $journal = $transferAction->execute(new TransferData(
            tenantId: $source->tenant_id,
            sourceAccountId: $source->id,
            destinationAccountId: $dest->id,
            amount: $amountCents,
            currency: $source->currency,
            description: "Web Simulator Transfer: {$source->name} -> {$dest->name}",
            idempotencyKey: 'sim-' . uniqid()
        ));

        return response()->json([
            'success' => true,
            'message' => "Successfully transferred \${$validated['amount_dollars']} from {$source->name} to {$dest->name}",
            'journal_reference' => $journal->reference_id,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 422);
    }
});

Route::post('/web/quick-hold', function (Request $request, CreateHoldAction $createHoldAction) {
    $validated = $request->validate([
        'source_id' => 'required|uuid|exists:accounts,id',
        'escrow_id' => 'required|uuid|exists:accounts,id',
        'amount_dollars' => 'required|numeric|min:1',
        'description' => 'nullable|string|max:255',
    ]);

    $amountCents = (int) round($validated['amount_dollars'] * 100);
    $source = Account::findOrFail($validated['source_id']);
    $escrow = Account::findOrFail($validated['escrow_id']);

    try {
        $hold = $createHoldAction->execute(
            sourceAccount: $source,
            escrowAccount: $escrow,
            amount: $amountCents,
            description: $validated['description'] ?? 'Web Pre-Auth Hold'
        );

        return response()->json([
            'success' => true,
            'message' => "Hold created: \${$validated['amount_dollars']} placed in escrow.",
            'hold_id' => $hold->id,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 422);
    }
});

Route::post('/web/void-hold/{hold}', function (Hold $hold, VoidHoldAction $voidAction) {
    try {
        $voided = $voidAction->execute($hold, 'Cancelled via Web Dashboard');
        $refundedDollars = number_format($voided->amount / 100, 2);
        return response()->json([
            'success' => true,
            'message' => "Hold released! \${$refundedDollars} returned to customer account.",
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 422);
    }
});
