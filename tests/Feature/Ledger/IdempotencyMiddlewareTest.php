<?php

declare(strict_types=1);

use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
