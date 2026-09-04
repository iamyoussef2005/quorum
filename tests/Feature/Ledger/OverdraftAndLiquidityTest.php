<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CreateJournalAction;
use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\AccountFrozenException;
use App\Domains\Ledger\Exceptions\CurrencyMismatchException;
use App\Domains\Ledger\Exceptions\InsufficientFundsException;
use App\Domains\Ledger\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->action = app(CreateJournalAction::class);
});

test('account without overdraft cannot drop below zero', function () {
    $account = Account::create([
        'account_number' => 'ACC-NO-OVERDRAFT',
        'name' => 'Zero Balance Account',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 10_000, // $100
        'allow_overdraft' => false,
    ]);

    $destination = Account::create([
        'account_number' => 'ACC-DEST',
        'name' => 'Destination',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $data = new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($account->id, 10_001), // Attempting to deduct $100.01
            EntryData::debit($destination->id, 10_001),
        ]
    );

    expect(fn () => $this->action->execute($data))->toThrow(InsufficientFundsException::class);

    expect($account->fresh()->cached_balance)->toBe(10_000);
});

test('account with overdraft can draw down up to the overdraft limit', function () {
    $overdraftAccount = Account::create([
        'account_number' => 'ACC-OVERDRAFT-ALLOWED',
        'name' => 'Credit Line Account',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 5_000,
        'allow_overdraft' => true,
        'overdraft_limit' => 20_000, // Can go down to -$200.00
    ]);

    $destination = Account::create([
        'account_number' => 'ACC-DEST-2',
        'name' => 'Destination 2',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $data = new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($overdraftAccount->id, 24_000), // New balance: 5,000 - 24,000 = -19,000
            EntryData::debit($destination->id, 24_000),
        ]
    );

    $journal = $this->action->execute($data);

    expect($journal)->not->toBeNull()
        ->and($overdraftAccount->fresh()->cached_balance)->toBe(-19_000);
});

test('frozen accounts reject any incoming or outgoing transaction', function () {
    $frozenAccount = Account::create([
        'account_number' => 'ACC-FROZEN',
        'name' => 'Sanctioned Account',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::FROZEN,
        'cached_balance' => 500_000,
    ]);

    $activeAccount = Account::create([
        'account_number' => 'ACC-ACTIVE',
        'name' => 'Normal Account',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 100_000,
    ]);

    $data = new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($frozenAccount->id, 1_000),
            EntryData::debit($activeAccount->id, 1_000),
        ]
    );

    expect(fn () => $this->action->execute($data))->toThrow(AccountFrozenException::class);
});

test('currency mismatch between accounts and journal is prohibited', function () {
    $usdAccount = Account::create([
        'account_number' => 'ACC-USD',
        'name' => 'USD Account',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 100_000,
    ]);

    $eurAccount = Account::create([
        'account_number' => 'ACC-EUR',
        'name' => 'EUR Account',
        'currency' => 'EUR',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 100_000,
    ]);

    $data = new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($usdAccount->id, 1_000),
            EntryData::debit($eurAccount->id, 1_000),
        ]
    );

    expect(fn () => $this->action->execute($data))->toThrow(CurrencyMismatchException::class);
});
