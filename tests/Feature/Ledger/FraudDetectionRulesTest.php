<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Exceptions\SuspiciousTransactionException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Services\FraudDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->detector = app(FraudDetector::class);

    $this->clearing = Account::create([
        'account_number' => 'SYS-CLEAR-FRAUD',
        'name' => 'Clearing',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 100_000_000,
    ]);

    $this->acc1 = Account::create([
        'account_number' => 'ACC-FRAUD-1',
        'name' => 'Account 1',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $this->acc2 = Account::create([
        'account_number' => 'ACC-FRAUD-2',
        'name' => 'Account 2',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    app(DepositFundsAction::class)->execute($this->acc1, $this->clearing, 100_000_000);
});

test('self-transfer is rejected by fraud detector', function () {
    expect(fn () => $this->detector->inspect($this->acc1->id, $this->acc1->id, 5_000))
        ->toThrow(SuspiciousTransactionException::class);
});

test('transaction exceeding unverified threshold is flagged', function () {
    // Attempting $600,000.00 (60,000,000 cents) which is above the 50,000,000 threshold
    expect(fn () => $this->detector->inspect($this->acc1->id, $this->acc2->id, 60_000_000))
        ->toThrow(SuspiciousTransactionException::class);
});

test('excessive rapid transfers trigger velocity limit security alert', function () {
    $transferAction = app(TransferFundsAction::class);

    // Execute 5 rapid transfers (the limit)
    for ($i = 0; $i < 5; $i++) {
        $transferAction->execute(new TransferData(
            tenantId: null,
            sourceAccountId: $this->acc1->id,
            destinationAccountId: $this->acc2->id,
            amount: 1_000,
            currency: 'USD',
            idempotencyKey: "velocity-test-{$i}"
        ));
    }

    // The 6th rapid transfer must trigger VELOCITY_LIMIT_EXCEEDED!
    expect(fn () => $this->detector->inspect($this->acc1->id, $this->acc2->id, 1_000))
        ->toThrow(SuspiciousTransactionException::class);
});

test('credit-normal wallets also enforce outgoing transfer velocity', function () {
    $make = fn ($name) => Account::create([
        'account_number' => $name, 'name' => $name, 'type' => 'liability', 'currency' => 'USD',
        'status' => 'active', 'allow_overdraft' => true, 'overdraft_limit' => 100000,
    ]);
    $source = $make('LIABILITY-SOURCE');
    $dest = $make('LIABILITY-DEST');
    $clearing = $make('LIABILITY-CLEARING');
    app(DepositFundsAction::class)->execute($source, $clearing, 10000);
    for ($i = 0; $i < 5; $i++) {
        app(TransferFundsAction::class)->execute(new TransferData(
            tenantId: null, sourceAccountId: $source->id, destinationAccountId: $dest->id, amount: 100, currency: 'USD'
        ));
    }
    expect(fn () => app(TransferFundsAction::class)->execute(new TransferData(
        tenantId: null, sourceAccountId: $source->id, destinationAccountId: $dest->id, amount: 100, currency: 'USD'
    )))->toThrow(SuspiciousTransactionException::class);
    expect($source->fresh()->cached_balance)->toBe(9500);
});
