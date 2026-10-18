<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\DepositController;
use App\Http\Controllers\Api\ExchangeRateController;
use App\Http\Controllers\Api\HoldController;
use App\Http\Controllers\Api\MetricsController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\TransferController;
use App\Http\Controllers\Api\WithdrawalController;
use Illuminate\Support\Facades\Route;

// Public Tenant Onboarding & System Observability
Route::post('/v1/tenants', [TenantController::class, 'store'])->name('tenants.store');

// Authenticated & Idempotency Protected Ledger Engine Routes
Route::prefix('v1')
    ->middleware(['tenant.auth', 'tenant.resources', 'idempotency'])
    ->group(function () {
        Route::get('/metrics', [MetricsController::class, 'index'])->name('metrics.index');
        // Accounts & Statements
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::get('/accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
        Route::get('/accounts/{account}/statement', [AccountController::class, 'statement'])->name('accounts.statement');

        // Transactions
        Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::post('/deposits', [DepositController::class, 'store'])->name('deposits.store');
        Route::post('/withdrawals', [WithdrawalController::class, 'store'])->name('withdrawals.store');

        // Two-Phase Escrow & Holds (Pre-Authorization & Settlement)
        Route::post('/holds', [HoldController::class, 'store'])->name('holds.store');
        Route::get('/holds/{hold}', [HoldController::class, 'show'])->name('holds.show');
        Route::post('/holds/{hold}/capture', [HoldController::class, 'capture'])->name('holds.capture');
        Route::post('/holds/{hold}/void', [HoldController::class, 'void'])->name('holds.void');

        // Multi-Currency FX Engine
        Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
        Route::post('/exchange-rates', [ExchangeRateController::class, 'store'])->name('exchange-rates.store');
        Route::post('/exchange-rates/convert', [ExchangeRateController::class, 'exchange'])->name('exchange-rates.convert');

        // Financial Audits
        Route::get('/audit/ledger', [AuditController::class, 'auditLedger'])->name('audit.ledger');
        Route::get('/audit/accounts/{account}', [AuditController::class, 'auditAccount'])->name('audit.account');
    });
