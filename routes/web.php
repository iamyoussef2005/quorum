<?php

use App\Http\Controllers\DemoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['demo', 'tenant.resources', 'idempotency'])->group(function () {
    Route::get('/', [DemoController::class, 'index']);
    Route::prefix('demo')->group(function () {
        Route::get('/state', [DemoController::class, 'state']);
        Route::post('/transfer', [DemoController::class, 'transfer'])->name('demo.transfer');
        Route::post('/holds', [DemoController::class, 'reserve'])->name('demo.reserve');
        Route::post('/holds/{hold}/capture', [DemoController::class, 'capture'])->name('demo.capture');
        Route::post('/holds/{hold}/release', [DemoController::class, 'release'])->name('demo.release');
        Route::post('/fx-quote', [DemoController::class, 'quote']);
        Route::post('/exchange', [DemoController::class, 'exchange'])->name('demo.exchange');
        Route::post('/reset', [DemoController::class, 'reset'])->name('demo.reset');
        Route::get('/accounts/{account}/statement', [DemoController::class, 'statement']);
        Route::get('/journals/{journal}', [DemoController::class, 'journal']);
    });
});
