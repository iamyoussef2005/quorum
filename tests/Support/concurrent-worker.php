<?php

declare(strict_types=1);

use App\Domains\Ledger\Actions\CaptureHoldAction;
use App\Domains\Ledger\Actions\TransferFundsAction;
use App\Domains\Ledger\Actions\VoidHoldAction;
use App\Domains\Ledger\DTOs\TransferData;
use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$data = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
$deadline = microtime(true) + 15;
while (! file_exists($data['barrier'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Timed out waiting for the concurrency barrier.');
    }
    usleep(10000);
}

// Deliberately hold the first database lock long enough for the other process
// to reach it. This exercises actual contention rather than a sequential loop.
$held = false;
DB::listen(function ($query) use (&$held) {
    if (! $held && str_contains(strtolower($query->sql), 'for update')) {
        $held = true;
        usleep(250000);
    }
});
$pid = DB::selectOne('select pg_backend_pid() as pid')->pid;
try {
    switch ($data['mode']) {
        case 'transfer':
            app(TransferFundsAction::class)->execute(new TransferData(
                tenantId: $data['tenant_id'] ?? null,
                sourceAccountId: $data['source'], destinationAccountId: $data['destination'],
                amount: $data['amount'], currency: 'USD'
            ));
            break;
        case 'capture':
            app(CaptureHoldAction::class)->execute(Hold::findOrFail($data['hold']), Account::findOrFail($data['destination']));
            break;
        case 'void':
            app(VoidHoldAction::class)->execute(Hold::findOrFail($data['hold']));
            break;
        case 'idempotency':
            $request = Request::create('/api/v1/transfers', 'POST', server: [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_API_KEY' => $data['api_key'], 'HTTP_X_IDEMPOTENCY_KEY' => $data['key'],
            ], content: json_encode($data['payload'], JSON_THROW_ON_ERROR));
            $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
            if ($response->getStatusCode() !== 201) {
                throw new RuntimeException($response->getContent());
            }
            echo json_encode(['ok' => true, 'pid' => $pid, 'replay' => $response->headers->get('X-Idempotent-Replay'), 'body' => $response->getContent()]);
            exit(0);
    }
    echo json_encode(['ok' => true, 'pid' => $pid]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'pid' => $pid, 'exception' => $e::class, 'message' => $e->getMessage()]);
}
