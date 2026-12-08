<?php

declare(strict_types=1);

namespace App\Demo;

use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\AuditLog;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\Hold;
use App\Domains\Ledger\Models\IdempotencyRecord;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Models\Tenant;
use App\Domains\Ledger\Models\WebhookDelivery;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoWorkspace
{
    public function forSession(Request $request): Tenant
    {
        $owner = hash('sha256', $request->session()->getId());
        $tenant = Tenant::find($request->session()->get('ledger_demo_tenant'));
        if ($tenant && data_get($tenant->settings, 'demo_owner') === $owner && $tenant->is_active) {
            return $tenant;
        }

        $tenant = DB::transaction(function () use ($owner) {
            $tenant = Tenant::create([
                'name' => 'Quorum Sandbox',
                'api_key_hash' => hash('sha256', Str::random(64)),
                'is_active' => true,
                'settings' => ['demo_owner' => $owner, 'sandbox' => true],
            ]);
            $this->populate($tenant);

            return $tenant;
        });
        $request->session()->put('ledger_demo_tenant', $tenant->id);

        return $tenant;
    }

    public function reset(Tenant $tenant, Request $request): void
    {
        abort_unless(data_get($tenant->settings, 'sandbox') === true
            && data_get($tenant->settings, 'demo_owner') === hash('sha256', $request->session()->getId()), 403);

        DB::transaction(function () use ($tenant) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            // These rows belong exclusively to this synthetic, session-owned workspace.
            foreach ([Hold::class, Journal::class, AuditLog::class, WebhookDelivery::class, IdempotencyRecord::class, Account::class] as $model) {
                $model::where('tenant_id', $tenant->id)->delete();
            }
            $this->populate($tenant);
        });
    }

    private function populate(Tenant $tenant): void
    {
        $create = fn ($name, $currency, $role, $person, $overdraft = false) => Account::create([
            'tenant_id' => $tenant->id, 'account_number' => 'DEMO-'.strtoupper(Str::random(12)),
            'name' => $name, 'currency' => $currency, 'type' => 'asset', 'status' => 'active',
            'allow_overdraft' => $overdraft, 'overdraft_limit' => $overdraft ? 100_000_000 : 0,
            'metadata' => ['role' => $role, 'person' => $person],
        ]);
        $usd = $create('USD clearing', 'USD', 'clearing', 'System', true);
        $create('EUR clearing', 'EUR', 'clearing', 'System', true);
        $alice = $create('Alice Johnson', 'USD', 'wallet', 'Alice');
        $bob = $create('Bob Smith', 'USD', 'wallet', 'Bob');
        $create('Bob Smith', 'EUR', 'wallet', 'Bob');
        $create('Northstar Hotel', 'USD', 'merchant', 'Northstar');
        $escrow = $create('Escrow vault', 'USD', 'escrow', 'System');
        $create('FX fee wallet', 'USD', 'fee', 'System');
        ExchangeRate::firstOrCreate(['base_currency' => 'USD', 'target_currency' => 'EUR'], [
            'rate' => '0.920000', 'fee_percentage' => '0.50', 'is_active' => true,
        ]);
        app(DepositFundsAction::class)->execute($alice, $usd, 500_000, description: 'Demo opening funds · Alice');
        app(DepositFundsAction::class)->execute($bob, $usd, 120_000, description: 'Demo opening funds · Bob');
        app(TransferFundsAction::class)->execute(new TransferData(
            tenantId: $tenant->id, sourceAccountId: $alice->id, destinationAccountId: $bob->id,
            amount: 35_000, currency: 'USD', description: 'Dinner with friends'
        ));
        app(CreateHoldAction::class)->execute($alice, $escrow, 20_000, description: 'Northstar Hotel · room reservation');
    }

    public function snapshot(Tenant $tenant): array
    {
        $auditor = app(LedgerAuditor::class);
        $accounts = Account::where('tenant_id', $tenant->id)->orderBy('created_at')->orderBy('id')->get();
        $journals = Journal::where('tenant_id', $tenant->id)->with('entries.account')->latest()->orderByDesc('id')->limit(30)->get();

        return [
            'accounts' => $accounts->map(fn ($account) => [
                'id' => $account->id, 'number' => $account->account_number, 'name' => $account->name,
                'currency' => $account->currency, 'balance' => $account->cached_balance,
                'role' => $account->metadata['role'], 'person' => $account->metadata['person'],
                'healthy' => $auditor->auditAccount($account)['is_healthy'],
            ]),
            'journals' => $journals->map(fn ($journal) => $this->journal($journal)),
            'journal_count' => Journal::where('tenant_id', $tenant->id)->count(),
            'entry_count' => DB::table('ledger_entries')->join('journals', 'journals.id', '=', 'ledger_entries.journal_id')->where('journals.tenant_id', $tenant->id)->count(),
            'holds' => Hold::where('tenant_id', $tenant->id)->latest()->orderByDesc('id')->limit(20)->get()->map(fn ($hold) => [
                'id' => $hold->id, 'amount' => $hold->amount, 'currency' => $hold->currency,
                'status' => $hold->status, 'active' => $hold->isActive(), 'description' => $hold->description,
                'account_id' => $hold->account_id, 'journal_id' => $hold->journal_id,
                'capture_journal_id' => $hold->capture_journal_id, 'void_journal_id' => $hold->void_journal_id,
                'expires_at' => $hold->expires_at?->toIso8601String(),
            ]),
            'rates' => ExchangeRate::where('is_active', true)->where('base_currency', 'USD')->where('target_currency', 'EUR')->get(),
            'audit' => $auditor->auditGlobalLedger($tenant->id),
            'updated_at' => now()->toIso8601String(),
        ];
    }

    public function journal(Journal $journal): array
    {
        $journal->loadMissing('entries.account');

        return [
            'id' => $journal->id, 'reference' => $journal->reference_id, 'type' => $journal->type->value,
            'currency' => $journal->currency, 'amount' => $journal->amount, 'description' => $journal->description,
            'created_at' => $journal->created_at->toIso8601String(), 'balanced' => $journal->isBalanced(),
            'entries' => $journal->entries->map(fn ($entry) => [
                'account_id' => $entry->account_id, 'account_name' => $entry->account->name,
                'amount' => $entry->amount, 'direction' => $entry->direction->value,
                'running_balance' => $entry->running_balance,
            ]),
        ];
    }
}
