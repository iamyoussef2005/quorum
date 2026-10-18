<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CreateJournalAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\DTOs\EntryData;
use App\Domains\Ledger\DTOs\JournalData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Enums\JournalType;
use App\Domains\Ledger\Exceptions\UnbalancedJournalException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Journal;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->action = app(CreateJournalAction::class);
    $this->auditor = app(LedgerAuditor::class);

    $this->accountA = Account::create([
        'account_number' => 'ACC-TEST-A',
        'name' => 'Account A',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $this->accountB = Account::create([
        'account_number' => 'ACC-TEST-B',
        'name' => 'Account B',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $clearing = Account::create([
        'account_number' => 'ACC-CLEARING',
        'name' => 'Clearing',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 10_000_000,
    ]);

    $depositAction = app(DepositFundsAction::class);
    $depositAction->execute($this->accountA, $clearing, 100_000);
    $depositAction->execute($this->accountB, $clearing, 50_000);
});

test('unbalanced journal throws UnbalancedJournalException and rolls back', function () {
    expect(fn () => new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($this->accountA->id, 10_000),
            EntryData::debit($this->accountB->id, 9_999), // 1 cent discrepancy!
        ]
    ))->toThrow(UnbalancedJournalException::class);

    // Ensure balances remained untouched
    expect($this->accountA->fresh()->cached_balance)->toBe(100_000)
        ->and($this->accountB->fresh()->cached_balance)->toBe(50_000);
});

test('balanced journal correctly records entries and updates cached balances', function () {
    $journalData = new JournalData(
        tenantId: null,
        type: JournalType::TRANSFER,
        currency: 'USD',
        entries: [
            EntryData::credit($this->accountA->id, 25_000), // Decreases Asset A by $250
            EntryData::debit($this->accountB->id, 25_000),  // Increases Asset B by $250
        ],
        description: 'Test balanced transfer'
    );

    $journal = $this->action->execute($journalData);

    expect($journal)->not->toBeNull()
        ->and($journal->entries)->toHaveCount(2)
        ->and($this->accountA->fresh()->cached_balance)->toBe(75_000)
        ->and($this->accountB->fresh()->cached_balance)->toBe(75_000);

    // Audit verification
    expect($this->accountA->fresh()->isAuditedAndBalanced())->toBeTrue()
        ->and($this->accountB->fresh()->isAuditedAndBalanced())->toBeTrue();

    $globalAudit = $this->auditor->auditGlobalLedger();
    expect($globalAudit['is_healthy'])->toBeTrue()
        ->and($globalAudit['unbalanced_count'])->toBe(0);
});

test('auditor detects journals missing their entries', function () {
    Journal::create([
        'reference_id' => 'MISSING-ENTRIES', 'type' => 'transfer', 'status' => 'committed', 'currency' => 'USD', 'amount' => 100,
    ]);
    $report = $this->auditor->auditGlobalLedger();
    expect($report['is_healthy'])->toBeFalse()->and($report['unbalanced_count'])->toBe(1);
});

test('auditor detects a journal header amount that disagrees with its balanced entries', function () {
    $journal = $this->action->execute(new JournalData(
        tenantId: null, type: JournalType::TRANSFER, currency: 'USD',
        entries: [EntryData::credit($this->accountA->id, 100), EntryData::debit($this->accountB->id, 100)]
    ));
    $journal->update(['amount' => 99]);
    expect($this->auditor->auditGlobalLedger()['is_healthy'])->toBeFalse();
});
