<?php

use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Models\Tenant;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('seeding twice preserves ledger balances and the local demo renders actual data', function () {
    $this->seed();
    $balances = Account::orderBy('id')->pluck('cached_balance', 'id')->all();
    $journalCount = Journal::count();
    $this->seed();
    expect(Account::orderBy('id')->pluck('cached_balance', 'id')->all())->toBe($balances)
        ->and(Journal::count())->toBe($journalCount)
        ->and(app(LedgerAuditor::class)->auditGlobalLedger()['is_healthy'])->toBeTrue()
        ->and(Tenant::first()->webhook_url)->toBeNull();
    foreach (Account::all() as $account) {
        expect($account->isAuditedAndBalanced())->toBeTrue();
    }
    config(['ledger.demo_enabled' => true]);
    $this->get('/')->assertOk()->assertSee('Local demo')->assertSee('EUR');
});
