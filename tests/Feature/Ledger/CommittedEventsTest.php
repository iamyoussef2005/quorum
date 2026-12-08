<?php

use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Tenant;
use App\Jobs\DispatchTenantWebhookJob;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(DatabaseMigrations::class);

test('webhooks are queued only after the outermost transaction commits', function () {
    Queue::fake();
    $tenant = Tenant::createWithApiKey('Events tenant', 'https://example.com/hook')['tenant'];
    $make = fn ($number) => Account::create([
        'tenant_id' => $tenant->id, 'account_number' => $number, 'name' => $number,
        'type' => 'asset', 'currency' => 'USD', 'status' => 'active',
        'allow_overdraft' => true, 'overdraft_limit' => 10000,
    ]);
    $source = $make('SOURCE');
    $destination = $make('DEST');
    DB::transaction(function () use ($source, $destination) {
        app(DepositFundsAction::class)->execute($destination, $source, 100);
        Queue::assertNotPushed(DispatchTenantWebhookJob::class);
    });
    Queue::assertPushed(DispatchTenantWebhookJob::class, 1);

    try {
        DB::transaction(function () use ($source, $destination) {
            app(DepositFundsAction::class)->execute($destination, $source, 100);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    Queue::assertPushed(DispatchTenantWebhookJob::class, 1);
    expect($destination->fresh()->cached_balance)->toBe(100);
});

test('webhook signature matches the exact transmitted body', function () {
    Http::fake(['https://example.com/hook' => Http::response('', 204)]);
    $tenant = Tenant::createWithApiKey('Webhook tenant', 'https://example.com/hook')['tenant'];
    $payload = ['description' => 'Payment / فاتورة', 'amount' => 100];
    (new DispatchTenantWebhookJob($tenant->id, 'journal.committed', $payload))->handle();
    Http::assertSent(fn ($request) => $request->hasHeader('X-Quorum-Signature', hash_hmac('sha256', $request->body(), $tenant->webhook_secret))
        && json_decode($request->body(), true) === $payload);
    $this->assertDatabaseHas('webhook_deliveries', ['tenant_id' => $tenant->id, 'status' => 'success']);
});
