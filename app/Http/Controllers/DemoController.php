<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Demo\DemoWorkspace;
use App\Domains\Ledger\Actions\CaptureHoldAction;
use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\ExchangeCurrencyAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\Hold;
use App\Domains\Ledger\Models\Journal;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DemoController extends Controller
{
    public function __construct(private DemoWorkspace $workspace) {}

    public function index(Request $request): View
    {
        return view('welcome', ['initialState' => $this->workspace->snapshot($request->attributes->get('tenant'))]);
    }

    public function state(Request $request): JsonResponse
    {
        return response()->json($this->workspace->snapshot($request->attributes->get('tenant')));
    }

    private function amount(Request $request): int
    {
        $validated = $request->validate(['amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,6})(?:\.\d{1,2})?$/']]);
        $minor = BigDecimal::of($validated['amount'])->multipliedBy(100)->toInt();
        if ($minor <= 0) {
            throw new \InvalidArgumentException('Enter an amount greater than zero, with at most two decimal places.');
        }

        return $minor;
    }

    private function account(Request $request, string $field): Account
    {
        $validated = $request->validate([$field => ['required', 'uuid', $this->tenantAccountRule($request)]]);
        $account = Account::where('tenant_id', $request->attributes->get('tenant_id'))->findOrFail($validated[$field]);
        abort_unless(in_array($account->metadata['role'] ?? null, ['wallet', 'merchant'], true), 422, 'Choose a customer or merchant wallet.');

        return $account;
    }

    private function systemAccount(Request $request, string $role, string $currency): Account
    {
        return Account::where('tenant_id', $request->attributes->get('tenant_id'))->where('currency', $currency)->where('metadata->role', $role)->firstOrFail();
    }

    private function result(Request $request, string $message, array $details = []): JsonResponse
    {
        return response()->json($details + ['message' => $message, 'state' => $this->workspace->snapshot($request->attributes->get('tenant'))]);
    }

    public function transfer(Request $request, TransferFundsAction $action): JsonResponse
    {
        $source = $this->account($request, 'source_id');
        $destination = $this->account($request, 'destination_id');
        $journal = $action->execute(new TransferData(
            tenantId: $source->tenant_id, sourceAccountId: $source->id, destinationAccountId: $destination->id,
            amount: $this->amount($request), currency: $source->currency, description: 'Playground · wallet transfer'
        ));

        return $this->result($request, 'Transfer committed. The balances and balanced journal are saved together.', ['journal_ids' => [$journal->id]]);
    }

    public function reserve(Request $request, CreateHoldAction $action): JsonResponse
    {
        $source = $this->account($request, 'source_id');
        $request->validate(['description' => ['nullable', 'string', 'max:120']]);
        $hold = $action->execute($source, $this->systemAccount($request, 'escrow', $source->currency),
            $this->amount($request), description: $request->input('description') ?: 'Northstar Hotel · room reservation');

        return $this->result($request, 'Funds reserved in escrow. Capture the payment or release the reservation.', ['hold_id' => $hold->id, 'journal_ids' => [$hold->journal_id]]);
    }

    public function capture(Request $request, Hold $hold, CaptureHoldAction $action): JsonResponse
    {
        $destination = $this->account($request, 'destination_id');
        $before = Journal::where('tenant_id', $hold->tenant_id)->pluck('id');
        $captured = $action->execute($hold, $destination, $this->amount($request));
        $ids = Journal::where('tenant_id', $hold->tenant_id)->whereNotIn('id', $before)->pluck('id');

        return $this->result($request, 'Payment captured. Any uncaptured amount was returned to the original wallet.', ['hold_id' => $captured->id, 'journal_ids' => $ids]);
    }

    public function release(Request $request, Hold $hold, VoidHoldAction $action): JsonResponse
    {
        $released = $action->execute($hold, 'Released from demo playground');

        return $this->result($request, 'Reservation released. The full amount is back in the customer wallet.', ['journal_ids' => [$released->void_journal_id]]);
    }

    public function quote(Request $request): JsonResponse
    {
        return response()->json(ExchangeRate::convert('USD', 'EUR', $this->amount($request)));
    }

    public function exchange(Request $request, ExchangeCurrencyAction $action): JsonResponse
    {
        $source = $this->account($request, 'source_id');
        $destination = $this->account($request, 'destination_id');
        abort_unless($source->currency === 'USD' && $destination->currency === 'EUR', 422, 'This scenario exchanges USD to EUR.');
        $result = $action->execute($source, $destination, $this->systemAccount($request, 'clearing', 'USD'),
            $this->systemAccount($request, 'clearing', 'EUR'), $this->systemAccount($request, 'fee', 'USD'),
            $this->amount($request), description: 'Playground · USD to EUR exchange');

        return $this->result($request, 'Exchange settled in two balanced journals. The fee stays in the USD fee wallet.', [
            'journal_ids' => [$result['source_journal']->id, $result['target_journal']->id], 'conversion' => $result['conversion_details'],
        ]);
    }

    public function statement(Request $request, Account $account): JsonResponse
    {
        return response()->json(['account_id' => $account->id, 'entries' => $account->entries()->with('journal')->latest('created_at')->orderByDesc('id')->limit(50)->get()->map(fn ($entry) => [
            'journal_id' => $entry->journal_id, 'reference' => $entry->journal->reference_id, 'description' => $entry->journal->description,
            'direction' => $entry->direction->value, 'amount' => $entry->amount, 'balance' => $entry->running_balance, 'created_at' => $entry->created_at->toIso8601String(),
        ])]);
    }

    public function journal(Request $request, Journal $journal): JsonResponse
    {
        abort_unless($journal->tenant_id === $request->attributes->get('tenant_id'), 404);

        return response()->json($this->workspace->journal($journal));
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate(['confirmation' => ['required', 'in:RESET']]);
        $this->workspace->reset($request->attributes->get('tenant'), $request);

        return $this->result($request, 'Your workspace is back to its opening balances. Other sessions are unchanged.');
    }
}
