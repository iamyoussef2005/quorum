<?php

use App\Domains\Ledger\Exceptions\AccountFrozenException;
use App\Domains\Ledger\Exceptions\CurrencyMismatchException;
use App\Domains\Ledger\Exceptions\IdempotencyConflictException;
use App\Domains\Ledger\Exceptions\InsufficientFundsException;
use App\Domains\Ledger\Exceptions\InvalidHoldStateException;
use App\Domains\Ledger\Exceptions\SuspiciousTransactionException;
use App\Domains\Ledger\Exceptions\TenantMismatchException;
use App\Domains\Ledger\Exceptions\UnbalancedJournalException;
use App\Http\Middleware\DemoAccess;
use App\Http\Middleware\EnsureTenantResources;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\TenantAuthenticationMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant.auth' => TenantAuthenticationMiddleware::class,
            'idempotency' => IdempotencyMiddleware::class,
            'tenant.resources' => EnsureTenantResources::class,
            'demo' => DemoAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (TenantMismatchException $e) {
            return response()->json(['error' => 'Tenant mismatch', 'message' => $e->getMessage()], 403);
        });
        $exceptions->render(function (InvalidHoldStateException $e) {
            return response()->json(['error' => 'Invalid hold state', 'message' => $e->getMessage()], 409);
        });
        $exceptions->render(function (InvalidArgumentException $e) {
            return response()->json(['error' => 'Invalid operation', 'message' => $e->getMessage()], 422);
        });
        $exceptions->render(function (InsufficientFundsException $e, Request $request) {
            $message = $request->is('demo/*')
                ? 'This wallet does not have enough available funds. Try a smaller amount or reset your demo.'
                : $e->getMessage();

            return response()->json(['error' => 'Insufficient Funds', 'message' => $message], 422);
        });

        $exceptions->render(function (UnbalancedJournalException $e) {
            return response()->json(['error' => 'Unbalanced Journal', 'message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (AccountFrozenException $e) {
            return response()->json(['error' => 'Account Frozen', 'message' => $e->getMessage()], 403);
        });

        $exceptions->render(function (CurrencyMismatchException $e) {
            return response()->json(['error' => 'Currency Mismatch', 'message' => $e->getMessage()], 422);
        });

        $exceptions->render(function (IdempotencyConflictException $e) {
            return response()->json(['error' => 'Idempotency Conflict', 'message' => $e->getMessage()], 409);
        });

        $exceptions->render(function (SuspiciousTransactionException $e) {
            return response()->json([
                'error' => 'Security Alert',
                'rule_violated' => $e->ruleViolated,
                'message' => $e->reason,
                'details' => $e->details,
            ], 403);
        });
    })->create();
