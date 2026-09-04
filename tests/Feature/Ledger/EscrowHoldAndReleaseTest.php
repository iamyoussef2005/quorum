<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CaptureHoldAction;
use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->createHoldAction = app(CreateHoldAction::class);
    $this->captureHoldAction = app(CaptureHoldAction::class);
    $this->voidHoldAction = app(VoidHoldAction::class);
    $this->auditor = app(LedgerAuditor::class);

    $this->clearing = Account::create([
        'account_number' => 'SYS-CLEAR-HOLD',
        'name' => 'System Clearing',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 10_000_000,
    ]);

    $this->customer = Account::create([
        'account_number' => 'ACC-CUST-HOLD',
        'name' => 'Customer Alice',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $this->escrow = Account::create([
        'account_number' => 'SYS-ESCROW-HOLD',
        'name' => 'System Escrow Holding Account',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $this->merchant = Account::create([
        'account_number' => 'ACC-MERCHANT-HOLD',
        'name' => 'Merchant Hotel Corp',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    // Fund Customer with $1,000.00 (100,000 cents)
    app(DepositFundsAction::class)->execute($this->customer, $this->clearing, 100_000);
});

test('pre-authorization hold reserves customer funds into escrow with double-entry integrity', function () {
    $hold = $this->createHoldAction->execute(
        sourceAccount: $this->customer,
        escrowAccount: $this->escrow,
        amount: 30_000, // $300 hold
        description: 'Hotel room deposit hold'
    );

    expect($hold->status)->toBe('active')
        ->and($this->customer->fresh()->cached_balance)->toBe(70_000)
        ->and($this->escrow->fresh()->cached_balance)->toBe(30_000);

    expect($this->auditor->auditGlobalLedger()['is_healthy'])->toBeTrue();
});

test('capturing an escrow hold settles payment to the merchant', function () {
    $hold = $this->createHoldAction->execute($this->customer, $this->escrow, 40_000);

    // Merchant captures full amount
    $captured = $this->captureHoldAction->execute($hold, $this->merchant);

    expect($captured->status)->toBe('captured')
        ->and($this->customer->fresh()->cached_balance)->toBe(60_000)
        ->and($this->escrow->fresh()->cached_balance)->toBe(0)
        ->and($this->merchant->fresh()->cached_balance)->toBe(40_000);

    expect($this->auditor->auditGlobalLedger()['is_healthy'])->toBeTrue();
});

test('partial capture refunds the uncaptured remainder to customer automatically', function () {
    $hold = $this->createHoldAction->execute($this->customer, $this->escrow, 50_000); // $500 held

    // Hotel only charges $350 on checkout, $150 should be released back
    $captured = $this->captureHoldAction->execute($hold, $this->merchant, 35_000);

    expect($captured->status)->toBe('captured')
        ->and($this->merchant->fresh()->cached_balance)->toBe(35_000)
        ->and($this->customer->fresh()->cached_balance)->toBe(65_000) // 100,000 - 35,000
        ->and($this->escrow->fresh()->cached_balance)->toBe(0);

    expect($this->auditor->auditGlobalLedger()['is_healthy'])->toBeTrue();
});

test('voiding a hold releases entire amount back to customer account', function () {
    $hold = $this->createHoldAction->execute($this->customer, $this->escrow, 25_000);

    expect($this->customer->fresh()->cached_balance)->toBe(75_000);

    $voided = $this->voidHoldAction->execute($hold, 'Ride was cancelled');

    expect($voided->status)->toBe('voided')
        ->and($this->customer->fresh()->cached_balance)->toBe(100_000) // Restored!
        ->and($this->escrow->fresh()->cached_balance)->toBe(0);

    expect($this->auditor->auditGlobalLedger()['is_healthy'])->toBeTrue();
});
