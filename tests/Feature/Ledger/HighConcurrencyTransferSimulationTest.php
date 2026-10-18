<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Services\LedgerAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('sequential transfer batches preserve double-entry integrity within velocity limits', function () {
    $transferAction = app(TransferFundsAction::class);
    $depositAction = app(DepositFundsAction::class);
    $auditor = app(LedgerAuditor::class);

    $clearing = Account::create([
        'account_number' => 'SYS-CLEARING',
        'name' => 'Clearing',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
        'allow_overdraft' => true,
        'overdraft_limit' => 100_000_000,
    ]);

    $alice = Account::create([
        'account_number' => 'ACC-ALICE-RAPID',
        'name' => 'Alice Wallet',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    $bob = Account::create([
        'account_number' => 'ACC-BOB-RAPID',
        'name' => 'Bob Wallet',
        'currency' => 'USD',
        'type' => AccountType::ASSET,
        'status' => AccountStatus::ACTIVE,
        'cached_balance' => 0,
    ]);

    // Fund Alice with $10,000 (1,000,000 cents)
    $depositAction->execute($alice, $clearing, 1_000_000);

    $iterations = 25;
    $amountPerTransfer = 10_000; // $100 per transfer

    for ($i = 1; $i <= $iterations; $i++) {
        if ($i % 5 === 1) {
            $this->travel(61)->seconds();
        }
        $transferAction->execute(new TransferData(
            tenantId: null,
            sourceAccountId: $alice->id,
            destinationAccountId: $bob->id,
            amount: $amountPerTransfer,
            currency: 'USD',
            description: "Rapid transfer batch #{$i}",
            idempotencyKey: "rapid-batch-{$i}"
        ));
    }

    $expectedAliceBalance = 1_000_000 - ($iterations * $amountPerTransfer); // 750,000 cents
    $expectedBobBalance = $iterations * $amountPerTransfer; // 250,000 cents

    expect($alice->fresh()->cached_balance)->toBe($expectedAliceBalance)
        ->and($bob->fresh()->cached_balance)->toBe($expectedBobBalance);

    // Strict double-entry ledger audits
    expect($alice->fresh()->isAuditedAndBalanced())->toBeTrue()
        ->and($bob->fresh()->isAuditedAndBalanced())->toBeTrue()
        ->and($clearing->fresh()->isAuditedAndBalanced())->toBeTrue();

    $globalAudit = $auditor->auditGlobalLedger();
    expect($globalAudit['is_healthy'])->toBeTrue()
        ->and($globalAudit['total_journals_audited'])->toBe($iterations + 1) // +1 for the deposit
        ->and($globalAudit['unbalanced_count'])->toBe(0);
});
