<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CreateHoldAction;
use App\Domains\Ledger\Actions\DepositFundsAction;
use App\Domains\Ledger\Exceptions\InsufficientFundsException;
use App\Domains\Ledger\Exceptions\InvalidHoldStateException;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Tenant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

function raceLedgerRequests(array $requests): array
{
    $barrier = storage_path('framework/testing/'.Str::uuid().'.go');
    $connection = config('database.connections.pgsql');
    $environment = [
        'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'),
        'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $connection['host'],
        'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => $connection['database'],
        'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'] ?? '',
        'DB_URL' => '', 'QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'null',
        'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
    ];
    $processes = [];
    try {
        foreach ($requests as $request) {
            $command = [PHP_BINARY];
            if (PHP_OS_FAMILY === 'Windows') {
                array_push($command, '-d', 'extension=php_pdo_pgsql.dll');
            }
            array_push($command, base_path('tests/Support/concurrent-worker.php'), json_encode($request + ['barrier' => $barrier], JSON_THROW_ON_ERROR));
            $process = new Process($command, base_path(), $environment, timeout: 30);
            $process->start();
            $processes[] = $process;
        }
        file_put_contents($barrier, 'start');
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
            $output = trim($process->getOutput());
            // Local PHP may print an extension startup warning before JSON.
            $results[] = json_decode(substr($output, strpos($output, '{')), true, flags: JSON_THROW_ON_ERROR);
        }
        expect(array_unique(array_column($results, 'pid')))->toHaveCount(count($requests));

        return $results;
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
        if (file_exists($barrier)) {
            unlink($barrier);
        }
    }
}

beforeEach(function () {
    expect(config('database.default'))->toBe('pgsql');
    $this->makeAccount = fn ($name, $tenant = null) => Account::create([
        'tenant_id' => $tenant, 'account_number' => $name, 'name' => $name,
        'type' => 'asset', 'currency' => 'USD', 'status' => 'active',
    ]);
    $this->fund = function ($account, $amount) {
        $clearing = ($this->makeAccount)('CLEARING', $account->tenant_id);
        $clearing->update(['allow_overdraft' => true, 'overdraft_limit' => 1000000]);
        app(DepositFundsAction::class)->execute($account, $clearing, $amount);
    };
});

test('competing withdrawals cannot spend the same available funds twice', function () {
    $source = ($this->makeAccount)('SOURCE');
    $destination = ($this->makeAccount)('DEST');
    ($this->fund)($source, 10000);
    $request = ['mode' => 'transfer', 'source' => $source->id, 'destination' => $destination->id, 'amount' => 8000];
    $results = raceLedgerRequests([$request, $request]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and(array_column($results, 'exception'))->toContain(InsufficientFundsException::class)
        ->and($source->fresh()->cached_balance)->toBe(2000)
        ->and($destination->fresh()->cached_balance)->toBe(8000)
        ->and($source->fresh()->isAuditedAndBalanced())->toBeTrue();
    $this->assertDatabaseCount('journals', 2);
});

test('capture competing with void settles a hold exactly once', function () {
    $source = ($this->makeAccount)('SOURCE');
    $escrow = ($this->makeAccount)('ESCROW');
    $merchant = ($this->makeAccount)('MERCHANT');
    ($this->fund)($source, 10000);
    $hold = app(CreateHoldAction::class)->execute($source, $escrow, 5000);
    $results = raceLedgerRequests([
        ['mode' => 'capture', 'hold' => $hold->id, 'destination' => $merchant->id],
        ['mode' => 'void', 'hold' => $hold->id],
    ]);
    expect(array_column($results, 'ok'))->toContain(true, false)
        ->and(array_column($results, 'exception'))->toContain(InvalidHoldStateException::class)
        ->and($escrow->fresh()->cached_balance)->toBe(0)
        ->and($source->fresh()->cached_balance + $merchant->fresh()->cached_balance)->toBe(10000);
    $this->assertDatabaseCount('journals', 3);
});

test('simultaneous HTTP retries commit once and return the same response', function () {
    $credentials = Tenant::createWithApiKey('Concurrent tenant');
    $source = ($this->makeAccount)('SOURCE', $credentials['tenant']->id);
    $destination = ($this->makeAccount)('DEST', $credentials['tenant']->id);
    ($this->fund)($source, 10000);
    $request = [
        'mode' => 'idempotency', 'api_key' => $credentials['plain_api_key'], 'key' => 'concurrent-retry',
        'payload' => ['source_account_id' => $source->id, 'destination_account_id' => $destination->id, 'amount' => 1000, 'currency' => 'USD'],
    ];
    $results = raceLedgerRequests([$request, $request]);
    expect(array_column($results, 'ok'))->toBe([true, true])
        ->and(array_column($results, 'replay'))->toContain('true')
        ->and($results[0]['body'])->toBe($results[1]['body'])
        ->and($source->fresh()->cached_balance)->toBe(9000);
    $this->assertDatabaseCount('journals', 2);
    $this->assertDatabaseCount('idempotency_records', 1);
});

test('opposing transfers acquire account locks without a circular wait', function () {
    $a = ($this->makeAccount)('A');
    $b = ($this->makeAccount)('B');
    ($this->fund)($a, 20000);
    app(DepositFundsAction::class)->execute($b, Account::where('account_number', 'CLEARING')->firstOrFail(), 20000);
    $results = raceLedgerRequests([
        ['mode' => 'transfer', 'source' => $a->id, 'destination' => $b->id, 'amount' => 1000],
        ['mode' => 'transfer', 'source' => $b->id, 'destination' => $a->id, 'amount' => 2000],
    ]);
    expect(array_column($results, 'ok'))->toBe([true, true])
        ->and($a->fresh()->cached_balance)->toBe(21000)
        ->and($b->fresh()->cached_balance)->toBe(19000)
        ->and($a->fresh()->isAuditedAndBalanced())->toBeTrue()
        ->and($b->fresh()->isAuditedAndBalanced())->toBeTrue();
});
