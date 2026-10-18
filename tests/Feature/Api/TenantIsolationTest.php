<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\CreateJournalAction;
use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\TenantMismatchException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $a = Tenant::createWithApiKey('Tenant A');
    $b = Tenant::createWithApiKey('Tenant B');
    $this->tenantA = $a['tenant'];
    $this->tenantB = $b['tenant'];
    $this->keyA = $a['plain_api_key'];
    $this->keyB = $b['plain_api_key'];
    $make = fn ($tenant, $number) => Account::create([
        'tenant_id' => $tenant->id, 'account_number' => $number, 'name' => $number,
        'currency' => 'USD', 'type' => 'asset', 'status' => 'active',
        'allow_overdraft' => true, 'overdraft_limit' => 1000000,
    ]);
    $this->own = $make($this->tenantA, 'A');
    $this->foreign = $make($this->tenantB, 'B');
    $this->escrow = $make($this->tenantB, 'B-ESCROW');
});

test('account details statements and audits cannot cross tenant boundaries', function () {
    foreach (['', '/statement'] as $suffix) {
        $this->withHeaders(['X-Api-Key' => $this->keyA])->getJson('/api/v1/accounts/'.$this->foreign->id.$suffix)->assertNotFound();
    }
    $this->getJson('/api/v1/audit/accounts/'.$this->foreign->id)->assertNotFound();
    $this->getJson('/api/v1/accounts')->assertOk()->assertJsonPath('total', 1);
});

test('all monetary endpoints reject foreign accounts without writing journals', function () {
    $this->withHeaders(['X-Api-Key' => $this->keyA]);
    $foreign = $this->foreign->id;
    $own = $this->own->id;
    $requests = [
        ['transfers', ['source_account_id' => $foreign, 'destination_account_id' => $own, 'amount' => 100, 'currency' => 'USD']],
        ['deposits', ['account_id' => $own, 'clearing_account_id' => $foreign, 'amount' => 100]],
        ['withdrawals', ['account_id' => $own, 'clearing_account_id' => $foreign, 'amount' => 100]],
        ['holds', ['source_account_id' => $own, 'escrow_account_id' => $foreign, 'amount' => 100]],
        ['exchange-rates/convert', ['source_account_id' => $own, 'destination_account_id' => $foreign,
            'clearing_source_id' => $own, 'clearing_target_id' => $foreign, 'amount' => 100]],
    ];
    foreach ($requests as [$path, $payload]) {
        $this->withHeaders(['X-Idempotency-Key' => 'foreign-'.$path])->postJson('/api/v1/'.$path, $payload)
            ->assertUnprocessable()->assertJsonStructure(['errors']);
    }
    $this->assertDatabaseCount('journals', 0);
});

test('foreign holds cannot be viewed captured or voided', function () {
    $hold = app(CreateHoldAction::class)->execute($this->foreign, $this->escrow, 100);
    $this->withHeaders(['X-Api-Key' => $this->keyA]);
    $this->getJson('/api/v1/holds/'.$hold->id)->assertNotFound();
    $this->postJson('/api/v1/holds/'.$hold->id.'/capture', ['destination_account_id' => $this->own->id])->assertNotFound();
    $this->postJson('/api/v1/holds/'.$hold->id.'/void')->assertNotFound();
    expect($hold->fresh()->status)->toBe('active');
    $this->assertDatabaseCount('journals', 1);
});

test('domain journal calls also enforce ownership', function () {
    expect(fn () => app(CreateJournalAction::class)->execute(new JournalData(
        tenantId: $this->tenantA->id, type: JournalType::TRANSFER, currency: 'USD',
        entries: [EntryData::credit($this->foreign->id, 100), EntryData::debit($this->own->id, 100)]
    )))->toThrow(TenantMismatchException::class);
    $this->assertDatabaseCount('journals', 0);
});

test('metrics require authentication and contain only the current tenant', function () {
    $this->getJson('/api/v1/metrics')->assertUnauthorized();
    $this->withHeaders(['X-Api-Key' => $this->keyA])->getJson('/api/v1/metrics')->assertOk()
        ->assertJsonPath('financial_metrics.active_accounts', 1);
});

test('ordinary tenants cannot change shared exchange rates', function () {
    $this->withHeaders(['X-Api-Key' => $this->keyA])->postJson('/api/v1/exchange-rates', [
        'base_currency' => 'USD', 'target_currency' => 'EUR', 'rate' => 0.9,
    ])->assertForbidden();
    $this->tenantA->update(['settings' => ['manage_exchange_rates' => true]]);
    $this->postJson('/api/v1/exchange-rates', [
        'base_currency' => 'USD', 'target_currency' => 'EUR', 'rate' => 0.9,
    ])->assertCreated();
});
