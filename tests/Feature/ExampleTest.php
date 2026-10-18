<?php

use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('demo is disabled by default including its mutation routes', function () {
    $this->get('/')->assertNotFound();
    $this->getJson('/demo/state')->assertNotFound();
    $this->postJson('/demo/transfer')->assertNotFound();
    $this->postJson('/demo/holds')->assertNotFound();
    $this->postJson('/demo/reset')->assertNotFound();
});

test('explicitly enabled local demo renders its tenant only', function () {
    config(['ledger.demo_enabled' => true]);
    Tenant::createWithApiKey(config('ledger.demo_tenant'));
    $this->get('/')->assertOk();
});

test('demo cannot be enabled in production', function () {
    config(['ledger.demo_enabled' => true]);
    app()->instance('env', 'production');
    $this->get('/')->assertNotFound();
});
