<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\ExchangeCurrencyAction;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Exceptions\InsufficientFundsException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->exchangeAction = app(ExchangeCurrencyAction::class);
    $this->auditor = app(LedgerAuditor::class);

    // Setup FX Rate: 1 USD = 0.90 EUR, 1.00% fee
    ExchangeRate::create([
        'base_currency' => 'USD',
        'target_currency' => 'EUR',
        'rate' => 0.900000,
        'fee_percentage' => 1.00,
        'is_active' => true,
    ]);

    $this->clearingUsd = Account::create([
        'account_number' => 'SYS-CLEARING-USD',
        'name' => 'Clearing USD',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 100_000_000,
    ]);

    $this->clearingEur = Account::create([
        'account_number' => 'SYS-CLEARING-EUR',
        'name' => 'Clearing EUR',
        'currency' => 'EUR',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 100_000_000,
    ]);

    $this->feeUsd = Account::create([
        'account_number' => 'SYS-FEES-USD',
        'name' => 'Platform FX Fee Wallet USD',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $this->aliceUsd = Account::create([
        'account_number' => 'ACC-ALICE-USD-WALLET',
        'name' => 'Alice USD',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $this->bobEur = Account::create([
        'account_number' => 'ACC-BOB-EUR-WALLET',
        'name' => 'Bob EUR',
        'currency' => 'EUR',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    // Fund Alice with $1,000 USD (100,000 cents)
    app(DepositFundsAction::class)->execute($this->aliceUsd, $this->clearingUsd, 100_000);
});

test('cross-currency exchange correctly converts amounts and maintains double-entry integrity', function () {
    // Alice sends $200 USD (20,000 cents)
    // Fee (1%): $2.00 (200 cents)
    // Net USD converted: $198.00 (19,800 cents)
    // EUR received (198 * 0.90): 178.20 EUR (17,820 cents)
    $result = $this->exchangeAction->execute(
        sourceAccount: $this->aliceUsd,
        destinationAccount: $this->bobEur,
        clearingSourceAccount: $this->clearingUsd,
        clearingTargetAccount: $this->clearingEur,
        feeAccount: $this->feeUsd,
        sourceAmount: 20_000,
        description: 'Cross-border remittance Alice -> Bob'
    );

    expect($result['source_journal'])->not->toBeNull()
        ->and($result['target_journal'])->not->toBeNull();

    // Check balances
    expect($this->aliceUsd->fresh()->cached_balance)->toBe(80_000) // 100,000 - 20,000
        ->and($this->bobEur->fresh()->cached_balance)->toBe(17_820)   // 178.20 EUR
        ->and($this->feeUsd->fresh()->cached_balance)->toBe(200); // $2.00 fee collected

    // Global audit must be 100% consistent across both currencies
    $audit = $this->auditor->auditGlobalLedger();
    expect($audit['is_healthy'])->toBeTrue()
        ->and($audit['unbalanced_count'])->toBe(0);
});

test('failed target leg rolls back source debit and fee collection', function () {
    $this->clearingEur->update(['allow_overdraft' => false]);
    expect(fn () => $this->exchangeAction->execute(
        $this->aliceUsd, $this->bobEur, $this->clearingUsd, $this->clearingEur, $this->feeUsd, 20000
    ))->toThrow(InsufficientFundsException::class);
    expect($this->aliceUsd->fresh()->cached_balance)->toBe(100000)
        ->and($this->feeUsd->fresh()->cached_balance)->toBe(0)
        ->and($this->bobEur->fresh()->cached_balance)->toBe(0);
    $this->assertDatabaseCount('journals', 1);
});

test('source clearing receives only the amount converted after fees', function () {
    $before = $this->clearingUsd->fresh()->cached_balance;
    $this->exchangeAction->execute($this->aliceUsd, $this->bobEur, $this->clearingUsd, $this->clearingEur, $this->feeUsd, 20000);
    expect($this->clearingUsd->fresh()->cached_balance - $before)->toBe(19800)
        ->and($this->feeUsd->fresh()->cached_balance)->toBe(200);
    $this->assertDatabaseCount('journals', 3);
});

test('decimal exchange conversion rounds half up at a minor unit boundary', function () {
    ExchangeRate::where('base_currency', 'USD')->update(['rate' => '0.500000', 'fee_percentage' => '0.00']);
    expect(ExchangeRate::convert('USD', 'EUR', 3)['target_amount'])->toBe(2);
});
