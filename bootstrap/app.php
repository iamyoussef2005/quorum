<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant.auth' => \App\Http\Middleware\TenantAuthenticationMiddleware::class,
            'idempotency' => \App\Http\Middleware\IdempotencyMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\App\Domains\Ledger\Exceptions\InsufficientFundsException $e) {
            return response()->json(['error' => 'Insufficient Funds', 'message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (\App\Domains\Ledger\Exceptions\UnbalancedJournalException $e) {
            return response()->json(['error' => 'Unbalanced Journal', 'message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (\App\Domains\Ledger\Exceptions\AccountFrozenException $e) {
            return response()->json(['error' => 'Account Frozen', 'message' => $e->getMessage()], 403);
        });

        $exceptions->render(function (\App\Domains\Ledger\Exceptions\CurrencyMismatchException $e) {
            return response()->json(['error' => 'Currency Mismatch', 'message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (\App\Domains\Ledger\Exceptions\IdempotencyConflictException $e) {
            return response()->json(['error' => 'Idempotency Conflict', 'message' => $e->getMessage()], 409);
        });

        $exceptions->render(function (\App\Domains\Ledger\Exceptions\SuspiciousTransactionException $e) {
            return response()->json([
                'error' => 'Security Alert',
                'rule_violated' => $e->ruleViolated,
                'message' => $e->reason,
                'details' => $e->details,
            ], 403);
        });
    })->create();
