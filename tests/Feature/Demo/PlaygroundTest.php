<?php

use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['ledger.demo_enabled' => true]);
    $this->withCredentials();
    $this->state = $this->getJson('/demo/state')->assertOk()->json();
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->alice = collect($this->state['accounts'])->first(fn ($a) => $a['person'] === 'Alice');
    $this->bob = collect($this->state['accounts'])->first(fn ($a) => $a['person'] === 'Bob' && $a['currency'] === 'USD');
    $this->eur = collect($this->state['accounts'])->first(fn ($a) => $a['person'] === 'Bob' && $a['currency'] === 'EUR');
    $this->merchant = collect($this->state['accounts'])->firstWhere('role', 'merchant');
    $this->tenantId = session('ledger_demo_tenant');
});

function demoPost($test, $path, $body = [], $key = null)
{
    return $test->withHeaders(['X-Idempotency-Key' => $key ?? (string) Str::uuid()])->postJson($path, $body);
}

test('a visitor can transfer inspect entries and open a statement', function () {
    $body = ['source_id' => $this->alice['id'], 'destination_id' => $this->bob['id'], 'amount' => '75.00'];
    $result = demoPost($this, '/demo/transfer', $body, 'demo-transfer')->assertOk();
    $journal = $result->json('journal_ids.0');
    $this->getJson('/demo/journals/'.$journal)->assertOk()->assertJsonPath('balanced', true)->assertJsonCount(2, 'entries');
    $this->getJson('/demo/accounts/'.$this->alice['id'].'/statement')->assertOk()->assertJsonPath('entries.0.amount', 7500);
    expect(Account::find($this->alice['id'])->cached_balance)->toBe(437500);
    demoPost($this, '/demo/transfer', $body, 'demo-transfer')->assertOk()->assertHeader('X-Idempotent-Replay', 'true');
    expect(Account::find($this->alice['id'])->cached_balance)->toBe(437500);
});

test('reservation partial capture refunds the remainder and exposes both journals', function () {
    $hold = demoPost($this, '/demo/holds', ['source_id' => $this->alice['id'], 'amount' => '200.00'])->assertOk()->json('hold_id');
    demoPost($this, '/demo/holds/'.$hold.'/capture', ['destination_id' => $this->merchant['id'], 'amount' => '150.00'])
        ->assertOk()->assertJsonCount(2, 'journal_ids');
    expect(Account::find($this->merchant['id'])->cached_balance)->toBe(15000)
        ->and(Account::find($this->alice['id'])->cached_balance)->toBe(430000);
});

test('FX quote and exchange settle the quoted amounts into the destination and fee wallets', function () {
    $quote = $this->postJson('/demo/fx-quote', ['amount' => '100.00'])->assertOk()->json();
    $result = demoPost($this, '/demo/exchange', ['source_id' => $this->alice['id'], 'destination_id' => $this->eur['id'], 'amount' => '100.00'])->assertOk();
    $result->assertJsonPath('conversion.target_amount', $quote['target_amount'])->assertJsonCount(2, 'journal_ids');
    expect(Account::find($this->eur['id'])->cached_balance)->toBe(9154)
        ->and(Account::where('tenant_id', $this->tenantId)->where('metadata->role', 'fee')->first()->cached_balance)->toBe(50);
});

test('insufficient funds and malformed amounts do not change balances', function () {
    foreach (['9999.00', '0', '-1', '1.001', '1e3'] as $amount) {
        demoPost($this, '/demo/transfer', ['source_id' => $this->alice['id'], 'destination_id' => $this->bob['id'], 'amount' => $amount])->assertUnprocessable();
    }
    expect(Account::find($this->alice['id'])->cached_balance)->toBe(445000);
    $this->assertDatabaseCount('journals', 4);
});

test('demo resource routes cannot read accounts or journals outside the workspace', function () {
    $this->seed();
    $foreign = Account::where('tenant_id', '!=', $this->tenantId)->firstOrFail();
    $foreignJournal = Journal::where('tenant_id', $foreign->tenant_id)->firstOrFail();
    $this->getJson('/demo/accounts/'.$foreign->id.'/statement')->assertNotFound();
    $this->getJson('/demo/journals/'.$foreignJournal->id)->assertNotFound();
    demoPost($this, '/demo/transfer', ['source_id' => $foreign->id, 'destination_id' => $this->bob['id'], 'amount' => '1.00'])->assertUnprocessable();
});

test('reset restores only the session workspace and preserves shared rates and other tenants', function () {
    $this->seed();
    $foreign = Account::where('tenant_id', '!=', $this->tenantId)->pluck('cached_balance', 'id')->all();
    $rates = ExchangeRate::pluck('rate', 'id')->all();
    demoPost($this, '/demo/transfer', ['source_id' => $this->alice['id'], 'destination_id' => $this->bob['id'], 'amount' => '75.00'])->assertOk();
    demoPost($this, '/demo/reset', ['confirmation' => 'RESET'])->assertOk()->assertJsonPath('state.journal_count', 4);
    $newAlice = Account::where('tenant_id', $this->tenantId)->where('metadata->person', 'Alice')->firstOrFail();
    expect($newAlice->cached_balance)->toBe(445000)
        ->and(Account::where('tenant_id', '!=', $this->tenantId)->pluck('cached_balance', 'id')->all())->toBe($foreign)
        ->and(ExchangeRate::pluck('rate', 'id')->all())->toBe($rates);
    $this->getJson('/demo/accounts/'.$this->alice['id'].'/statement')->assertNotFound();
});

test('a forged workspace session identifier never grants ownership of another tenant', function () {
    $this->seed();
    $foreign = Tenant::where('id', '!=', $this->tenantId)->firstOrFail();
    $this->withSession(['ledger_demo_tenant' => $foreign->id])->getJson('/demo/state')->assertOk();
    expect(session('ledger_demo_tenant'))->not->toBe($foreign->id);
    expect($foreign->fresh())->not->toBeNull();
});

test('monetary playground requests require a retry key and reset requires confirmation', function () {
    $this->postJson('/demo/transfer', ['source_id' => $this->alice['id'], 'destination_id' => $this->bob['id'], 'amount' => '1.00'])->assertUnprocessable()
        ->assertJsonPath('error', 'Provide an X-Idempotency-Key for monetary requests.');
    demoPost($this, '/demo/reset', [])->assertUnprocessable()->assertJsonValidationErrors('confirmation');
    expect(Account::find($this->alice['id'])->cached_balance)->toBe(445000);
});

test('a reservation can be released once and re-capture is rejected', function () {
    $hold = $this->state['holds'][0]['id'];
    demoPost($this, '/demo/holds/'.$hold.'/release')->assertOk();
    expect(Account::find($this->alice['id'])->cached_balance)->toBe(465000);
    demoPost($this, '/demo/holds/'.$hold.'/capture', ['destination_id' => $this->merchant['id'], 'amount' => '150.00'])->assertStatus(409);
    expect(Account::find($this->merchant['id'])->cached_balance)->toBe(0);
});
