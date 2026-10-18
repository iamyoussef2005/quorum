<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\IdempotencyRecord;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $apiKey = 'ak_test_idempotency_key_123';
    $this->tenant = Tenant::create([
        'name' => 'Idempotency Test Tenant',
        'api_key_hash' => hash('sha256', $apiKey),
        'is_active' => true,
    ]);

    $this->apiKey = $apiKey;

    $this->source = Account::create([
        'tenant_id' => $this->tenant->id,
        'account_number' => 'ACC-SRC-IDEM',
        'name' => 'Source Wallet',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 100_000,
    ]);

    $this->dest = Account::create([
        'tenant_id' => $this->tenant->id,
        'account_number' => 'ACC-DST-IDEM',
        'name' => 'Destination Wallet',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);
});

test('idempotency key prevents duplicate transfers and replays original response', function () {
    $idempotencyKey = 'idem-unique-transfer-999';

    $payload = [
        'source_account_id' => $this->source->id,
        'destination_account_id' => $this->dest->id,
        'amount' => 20_000, // $200
        'currency' => 'USD',
        'description' => 'First try payment',
    ];

    // Request 1: Original execution
    $response1 = $this->withHeaders([
        'X-Api-Key' => $this->apiKey,
        'X-Idempotency-Key' => $idempotencyKey,
    ])->postJson('/api/v1/transfers', $payload);

    $response1->assertStatus(201);
    expect($this->source->fresh()->cached_balance)->toBe(80_000)
        ->and($this->dest->fresh()->cached_balance)->toBe(20_000);

    // Request 2: Duplicate request replay with identical payload
    $response2 = $this->withHeaders([
        'X-Api-Key' => $this->apiKey,
        'X-Idempotency-Key' => $idempotencyKey,
    ])->postJson('/api/v1/transfers', $payload);

    $response2->assertStatus(201)
        ->assertHeader('X-Idempotent-Replay', 'true');

    // Crucial: Balances MUST remain exactly the same, no double-spending!
    expect($this->source->fresh()->cached_balance)->toBe(80_000)
        ->and($this->dest->fresh()->cached_balance)->toBe(20_000);
});

test('idempotency key with altered payload returns 422 validation conflict', function () {
    $idempotencyKey = 'idem-tamper-check-111';

    $payload1 = [
        'source_account_id' => $this->source->id,
        'destination_account_id' => $this->dest->id,
        'amount' => 10_000,
        'currency' => 'USD',
    ];

    $this->withHeaders([
        'X-Api-Key' => $this->apiKey,
        'X-Idempotency-Key' => $idempotencyKey,
    ])->postJson('/api/v1/transfers', $payload1)->assertStatus(201);

    // Request 2 with tampered amount using the same idempotency key
    $payload2 = [
        'source_account_id' => $this->source->id,
        'destination_account_id' => $this->dest->id,
        'amount' => 50_000, // Tampered!
        'currency' => 'USD',
    ];

    $response2 = $this->withHeaders([
        'X-Api-Key' => $this->apiKey,
        'X-Idempotency-Key' => $idempotencyKey,
    ])->postJson('/api/v1/transfers', $payload2);

    $response2->assertStatus(422)
        ->assertJsonFragment(['error' => 'Idempotency key was previously used with a different request payload.']);
});

test('idempotency key cannot replay a response from a different endpoint', function () {
    $headers = ['X-Api-Key' => $this->apiKey, 'X-Idempotency-Key' => 'same-key-different-path'];
    $body = ['source_account_id' => $this->source->id, 'destination_account_id' => $this->dest->id, 'amount' => 1000, 'currency' => 'USD'];
    $this->withHeaders($headers)->postJson('/api/v1/transfers', $body)->assertCreated();
    $this->postJson('/api/v1/holds', $body)->assertUnprocessable();
    $this->assertDatabaseCount('journals', 1);
    $this->assertDatabaseCount('holds', 0);
});

test('invalid keys fail validation without reserving records', function ($key) {
    $this->withHeaders(['X-Api-Key' => $this->apiKey, 'X-Idempotency-Key' => $key])
        ->postJson('/api/v1/transfers', [])->assertUnprocessable();
    $this->assertDatabaseCount('idempotency_records', 0);
})->with([' ', str_repeat('a', 129)]);

test('failed requests do not leave a processing record that prevents retry', function () {
    $headers = ['X-Api-Key' => $this->apiKey, 'X-Idempotency-Key' => 'retry-after-exception'];
    $body = ['source_account_id' => $this->source->id, 'destination_account_id' => $this->dest->id, 'amount' => 200000, 'currency' => 'USD'];
    $this->withHeaders($headers)->postJson('/api/v1/transfers', $body)->assertUnprocessable();
    expect(IdempotencyRecord::where('status', 'processing')->count())->toBe(0);
    $this->assertDatabaseCount('journals', 0);
});

test('a returned server error rolls back money and allows the same request to retry', function () {
    $fail = true;
    Route::post('/idempotency-failure-test', function () use (&$fail) {
        $journal = app(TransferFundsAction::class)->execute(new TransferData(
            tenantId: $this->tenant->id, sourceAccountId: $this->source->id,
            destinationAccountId: $this->dest->id, amount: 1000, currency: 'USD'
        ));

        return response()->json(['journal_id' => $journal->id], $fail ? 500 : 201);
    })->middleware(['tenant.auth', 'idempotency']);
    $this->withHeaders(['X-Api-Key' => $this->apiKey, 'X-Idempotency-Key' => 'failure-retry']);
    $this->postJson('/idempotency-failure-test', [])->assertStatus(500);
    expect($this->source->fresh()->cached_balance)->toBe(100000);
    $this->assertDatabaseCount('journals', 0);
    $this->assertDatabaseCount('idempotency_records', 0);
    $fail = false;
    $this->postJson('/idempotency-failure-test', [])->assertCreated();
    expect($this->source->fresh()->cached_balance)->toBe(99000);
    $this->assertDatabaseCount('journals', 1);
    $this->assertDatabaseCount('idempotency_records', 1);
});

test('monetary API requests require an idempotency key', function () {
    $this->withHeaders(['X-Api-Key' => $this->apiKey])->postJson('/api/v1/transfers', [
        'source_account_id' => $this->source->id, 'destination_account_id' => $this->dest->id,
        'amount' => 1000, 'currency' => 'USD',
    ])->assertUnprocessable()->assertJsonPath('error', 'Provide an X-Idempotency-Key for monetary requests.');
    $this->assertDatabaseCount('journals', 0);
});
