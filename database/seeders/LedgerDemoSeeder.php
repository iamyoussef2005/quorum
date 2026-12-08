<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Enums\AccountStatus;
use App\Domains\Ledger\Enums\AccountType;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LedgerDemoSeeder extends Seeder
{
    public function run(
        DepositFundsAction $depositAction,
        TransferFundsAction $transferAction
    ): void {
        DB::transaction(function () use ($depositAction, $transferAction) {
            if (Tenant::where('name', config('ledger.demo_tenant'))->whereHas('journals')->exists()) {
                $this->command?->info('Demo ledger already exists; keeping recorded balances intact.');

                return;
            }
            // 1. Create Demo Tenant
            $demoApiKey = 'ak_demo_'.Str::random(32);
            $webhookSecret = 'whsec_'.Str::random(32);

            $tenant = Tenant::updateOrCreate(
                ['name' => 'Quorum Global Bank Corp'],
                [
                    'api_key_hash' => hash('sha256', $demoApiKey),
                    'webhook_url' => null,
                    'webhook_secret' => $webhookSecret,
                    'is_active' => true,
                    'settings' => ['default_currency' => 'USD'],
                ]
            );

            // 2. Create System Clearing / Liquidity Account (Asset)
            $clearing = Account::updateOrCreate(
                ['account_number' => 'SYS-CLEARING-USD'],
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Central Clearing Liquidity Account',
                    'currency' => 'USD',
                    'type' => AccountType::ASSET,
                    'status' => AccountStatus::ACTIVE,
                    'cached_balance' => 0,
                    'allow_overdraft' => true,
                    'overdraft_limit' => 1_000_000_000, // 10 Million USD
                ]
            );

            // 3. Create Alice's Wallet Account (Asset)
            $alice = Account::updateOrCreate(
                ['account_number' => 'ACC-ALICE-USD'],
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Alice Johnson (Checking Wallet)',
                    'currency' => 'USD',
                    'type' => AccountType::ASSET,
                    'status' => AccountStatus::ACTIVE,
                    'cached_balance' => 0,
                    'allow_overdraft' => false,
                ]
            );

            // 4. Create Bob's Wallet Account (Asset)
            $bob = Account::updateOrCreate(
                ['account_number' => 'ACC-BOB-USD'],
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Bob Smith (Savings Wallet)',
                    'currency' => 'USD',
                    'type' => AccountType::ASSET,
                    'status' => AccountStatus::ACTIVE,
                    'cached_balance' => 0,
                    'allow_overdraft' => false,
                ]
            );

            // 5. Initial Deposit: Fund Alice with $5,000.00 (500,000 cents)
            $depositAction->execute(
                destinationAccount: $alice,
                clearingAccount: $clearing,
                amount: 500_000,
                idempotencyKey: 'seed-deposit-alice-001',
                description: 'Initial funding via Federal Reserve Wire'
            );

            // 6. Initial Deposit: Fund Bob with $1,200.00 (120,000 cents)
            $depositAction->execute(
                destinationAccount: $bob,
                clearingAccount: $clearing,
                amount: 120_000,
                idempotencyKey: 'seed-deposit-bob-001',
                description: 'Initial funding via Direct Deposit'
            );

            // 7. Initial P2P Transfer: Alice sends Bob $350.00 (35,000 cents)
            $transferAction->execute(new TransferData(
                tenantId: $tenant->id,
                sourceAccountId: $alice->id,
                destinationAccountId: $bob->id,
                amount: 35_000,
                currency: 'USD',
                description: 'P2P Payment for dinner',
                idempotencyKey: 'seed-transfer-alice-bob-001'
            ));

            // 8. Create Escrow Holding Account
            $escrow = Account::updateOrCreate(
                ['account_number' => 'SYS-ESCROW-USD'],
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'System Escrow Holding Vault',
                    'currency' => 'USD',
                    'type' => AccountType::ASSET,
                    'status' => AccountStatus::ACTIVE,
                    'cached_balance' => 0,
                ]
            );

            // 9. Create EUR Clearing and Bob EUR Wallet
            $clearingEur = Account::updateOrCreate(
                ['account_number' => 'SYS-CLEARING-EUR'],
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'European Central Clearing EUR',
                    'currency' => 'EUR',
                    'type' => AccountType::ASSET,
                    'status' => AccountStatus::ACTIVE,
                    'cached_balance' => 0,
                    'allow_overdraft' => true,
                    'overdraft_limit' => 1_000_000_000,
                ]
            );

            $bobEur = Account::updateOrCreate(
                ['account_number' => 'ACC-BOB-EUR'],
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Bob Smith (European EUR Wallet)',
                    'currency' => 'EUR',
                    'type' => AccountType::ASSET,
                    'status' => AccountStatus::ACTIVE,
                    'cached_balance' => 0,
                ]
            );

            // 10. Seed Exchange Rates
            ExchangeRate::updateOrCreate(
                ['base_currency' => 'USD', 'target_currency' => 'EUR'],
                ['rate' => 0.920000, 'fee_percentage' => 0.50, 'is_active' => true]
            );

            ExchangeRate::updateOrCreate(
                ['base_currency' => 'EUR', 'target_currency' => 'USD'],
                ['rate' => 1.087000, 'fee_percentage' => 0.50, 'is_active' => true]
            );

            ExchangeRate::updateOrCreate(
                ['base_currency' => 'USD', 'target_currency' => 'SAR'],
                ['rate' => 3.750000, 'fee_percentage' => 0.25, 'is_active' => true]
            );

            // 11. Create a Demo Pre-Authorization Hold: $200 held from Alice for a hotel booking
            $createHoldAction = app(CreateHoldAction::class);
            $createHoldAction->execute(
                sourceAccount: $alice,
                escrowAccount: $escrow,
                amount: 20_000,
                description: 'Luxury Suites Hotel Pre-Authorization Hold',
                idempotencyKey: 'seed-hold-alice-001'
            );

            $this->command?->info("Demo Tenant created with API Key: {$demoApiKey}");
            $this->command?->info('Alice Balance: $'.($alice->fresh()->cached_balance / 100));
            $this->command?->info('Bob Balance: $'.($bob->fresh()->cached_balance / 100));
            $this->command?->info('Active Hold Created: $200.00 held in Escrow');
        });
    }
}
