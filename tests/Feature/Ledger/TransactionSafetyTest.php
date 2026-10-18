<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CaptureHoldAction;
use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\Events\JournalCommittedEvent;
use App\Domains\Ledger\Exceptions\AccountFrozenException;
use App\Domains\Ledger\Exceptions\InvalidHoldStateException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $make = fn ($number) => Account::create([
        'account_number' => $number, 'name' => $number, 'currency' => 'USD',
        'type' => 'asset', 'status' => 'active', 'allow_overdraft' => false,
    ]);
    $this->clearing = $make('CLEAR');
    $this->clearing->update(['allow_overdraft' => true, 'overdraft_limit' => 1000000]);
    $this->customer = $make('CUSTOMER');
    $this->escrow = $make('ESCROW');
    $this->merchant = $make('MERCHANT');
    app(DepositFundsAction::class)->execute($this->customer, $this->clearing, 10000);
});

test('failure to persist a hold rolls back its journal balance updates and events', function () {
    Event::fake([JournalCommittedEvent::class]);
    Hold::creating(fn () => throw new RuntimeException('Simulated storage failure'));
    try {
        expect(fn () => app(CreateHoldAction::class)->execute($this->customer, $this->escrow, 1000))->toThrow(RuntimeException::class);
    } finally {
        Hold::flushEventListeners();
    }
    expect($this->customer->fresh()->cached_balance)->toBe(10000)
        ->and($this->escrow->fresh()->cached_balance)->toBe(0);
    $this->assertDatabaseCount('journals', 1);
    $this->assertDatabaseCount('holds', 0);
    Event::assertNotDispatched(JournalCommittedEvent::class);
});

test('partial capture failure also rolls back the merchant payment', function () {
    $hold = app(CreateHoldAction::class)->execute($this->customer, $this->escrow, 1000);
    $this->customer->update(['status' => 'frozen']);
    expect(fn () => app(CaptureHoldAction::class)->execute($hold, $this->merchant, 600))
        ->toThrow(AccountFrozenException::class);
    expect($hold->fresh()->status)->toBe('active')
        ->and($this->escrow->fresh()->cached_balance)->toBe(1000)
        ->and($this->merchant->fresh()->cached_balance)->toBe(0);
    $this->assertDatabaseCount('journals', 2);
});

test('a hold can only settle once', function () {
    $hold = app(CreateHoldAction::class)->execute($this->customer, $this->escrow, 1000);
    app(CaptureHoldAction::class)->execute($hold, $this->merchant);
    expect(fn () => app(CaptureHoldAction::class)->execute($hold, $this->merchant))->toThrow(InvalidHoldStateException::class);
    expect(fn () => app(VoidHoldAction::class)->execute($hold))->toThrow(InvalidHoldStateException::class);
    expect($this->merchant->fresh()->cached_balance)->toBe(1000);
});

test('expired holds reject capture but can be released', function () {
    $hold = app(CreateHoldAction::class)->execute($this->customer, $this->escrow, 1000);
    $this->travel(8)->days();
    expect(fn () => app(CaptureHoldAction::class)->execute($hold, $this->merchant))->toThrow(InvalidHoldStateException::class);
    app(VoidHoldAction::class)->execute($hold, 'Expired hold release');
    expect($this->customer->fresh()->cached_balance)->toBe(10000)
        ->and($this->escrow->fresh()->cached_balance)->toBe(0);
});

test('capture rejects amounts outside the reserved range', function ($amount) {
    $hold = app(CreateHoldAction::class)->execute($this->customer, $this->escrow, 1000);
    expect(fn () => app(CaptureHoldAction::class)->execute($hold, $this->merchant, $amount))->toThrow(InvalidArgumentException::class);
    expect($hold->fresh()->status)->toBe('active');
})->with([0, -1, 1001]);

test('scheduled expiry releases funds once and marks the reservation expired', function () {
    $hold = app(CreateHoldAction::class)->execute($this->customer, $this->escrow, 1000);
    $this->travel(8)->days();
    $this->artisan('ledger:release-expired-holds')->assertSuccessful();
    $this->artisan('ledger:release-expired-holds')->assertSuccessful();
    expect($hold->fresh()->status)->toBe('expired')
        ->and($this->customer->fresh()->cached_balance)->toBe(10000);
    $this->assertDatabaseCount('journals', 3);
});
