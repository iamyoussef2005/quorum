<?php

declare(strict_types=1);

use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('full end-to-end ledger api flow works seamlessly', function () {
    Http::fake();

    // 1. Onboard Tenant
    $tenantResponse = $this->postJson('/api/v1/tenants', [
        'name' => 'Quorum Payments Inc',
        'webhook_url' => 'https://api.example.com/webhooks',
    ]);

    $tenantResponse->assertStatus(201);
    $apiKey = $tenantResponse->json('api_key');
    $tenantId = $tenantResponse->json('tenant.id');

    expect($apiKey)->toStartWith('ak_');

    // 2. Create Clearing Account
    $clearingResponse = $this->withHeaders(['X-Api-Key' => $apiKey])
        ->postJson('/api/v1/accounts', [
            'name' => 'System Clearing USD',
            'currency' => 'USD',
            'type' => AccountType::ASSET->value,
            'allow_overdraft' => true,
            'overdraft_limit' => 1_000_000_000,
        ]);
    $clearingResponse->assertStatus(201);
    $clearingId = $clearingResponse->json('id');

    // 3. Create User Wallet
    $userWalletResponse = $this->withHeaders(['X-Api-Key' => $apiKey])
        ->postJson('/api/v1/accounts', [
            'name' => 'Customer Alice Wallet',
            'currency' => 'USD',
            'type' => AccountType::ASSET->value,
        ]);
    $userWalletResponse->assertStatus(201);
    $walletId = $userWalletResponse->json('id');

    // 4. Deposit $1,500.00 (150,000 cents)
    $depositResponse = $this->withHeaders(['X-Api-Key' => $apiKey])
        ->withHeaders(['X-Idempotency-Key' => 'initial-deposit'])
        ->postJson('/api/v1/deposits', [
            'account_id' => $walletId,
            'clearing_account_id' => $clearingId,
            'amount' => 150_000,
            'description' => 'Initial card deposit',
        ]);
    $depositResponse->assertStatus(201);

    // 5. Check statement
    $statementResponse = $this->withHeaders(['X-Api-Key' => $apiKey])
        ->getJson("/api/v1/accounts/{$walletId}/statement");
    $statementResponse->assertStatus(200)
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.running_balance', 150_000);

    // 6. Check single account audit
    $auditResponse = $this->withHeaders(['X-Api-Key' => $apiKey])
        ->getJson("/api/v1/audit/accounts/{$walletId}");
    $auditResponse->assertStatus(200)
        ->assertJsonPath('is_healthy', true)
        ->assertJsonPath('discrepancy', 0);

    // 7. Check global ledger audit
    $globalAuditResponse = $this->withHeaders(['X-Api-Key' => $apiKey])
        ->getJson('/api/v1/audit/ledger');
    $globalAuditResponse->assertStatus(200)
        ->assertJsonPath('is_healthy', true)
        ->assertJsonPath('unbalanced_count', 0);
});
