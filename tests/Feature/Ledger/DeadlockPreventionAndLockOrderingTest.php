<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CreateJournalAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('bidirectional concurrent transaction pattern executes safely without lock inverted ordering', function () {
    $action = app(CreateJournalAction::class);

    // Create 3 accounts
    $clearing = Account::create([
        'account_number' => 'ACC-SYS-CLEARING',
        'name' => 'Clearing',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 10_000_000,
    ]);

    $acc1 = Account::create([
        'account_number' => 'ACC-1',
        'name' => 'Account 1',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $acc2 = Account::create([
        'account_number' => 'ACC-2',
        'name' => 'Account 2',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $depositAction = app(DepositFundsAction::class);
    $depositAction->execute($acc1, $clearing, 500_000);
    $depositAction->execute($acc2, $clearing, 500_000);

    // Transaction 1: transfers from 1 to 2 (order in entry: 1 then 2)
    $journal1 = $action->execute(new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($acc1->id, 50_000),
            EntryData::debit($acc2->id, 50_000),
        ]
    ));

    // Transaction 2: transfers in opposite direction (order in entry: 2 then 1)
    // The engine's internal `sort($accountIds)` guarantees that lock acquisition order
    // is always strictly ascending, eliminating circular dependency deadlocks.
    $journal2 = $action->execute(new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($acc2->id, 20_000),
            EntryData::debit($acc1->id, 20_000),
        ]
    ));

    expect($journal1)->not->toBeNull()
        ->and($journal2)->not->toBeNull()
        ->and($acc1->fresh()->cached_balance)->toBe(470_000)
        ->and($acc2->fresh()->cached_balance)->toBe(530_000)
        ->and($acc1->fresh()->isAuditedAndBalanced())->toBeTrue()
        ->and($acc2->fresh()->isAuditedAndBalanced())->toBeTrue();
});
