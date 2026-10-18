<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Ledger\Models\IdempotencyRecord;
use App\Domains\Ledger\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        $key = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');
        if ($key === null) {
            if ($request->routeIs('transfers.store', 'deposits.store', 'withdrawals.store', 'holds.store', 'holds.capture', 'holds.void', 'exchange-rates.convert', 'demo.*')) {
                return response()->json(['error' => 'Provide an X-Idempotency-Key for monetary requests.'], 422);
            }

            return $next($request);
        }
        if (! is_string($key) || trim($key) === '' || strlen($key) > 128) {
            return response()->json(['error' => 'Idempotency key must contain 1 to 128 characters.'], 422);
        }

        $tenantId = $request->attributes->get('tenant_id');
        $hash = hash('sha256', $request->method()."\n".$request->getRequestUri()."\n".$request->getContent());

        // Serialize keyed requests per tenant. The result and all ledger writes commit
        // together: a crash rolls both back, so no processing lease can get stranded.
        return DB::transaction(function () use ($request, $next, $key, $tenantId, $hash) {
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $record = IdempotencyRecord::where('tenant_id', $tenantId)->where('key', $key)->first();
            if ($record) {
                if ($record->request_hash !== $hash) {
                    return response()->json(['error' => 'Idempotency key was previously used with a different request payload.'], 422);
                }
                if ($record->status !== 'completed') {
                    return response()->json(['error' => 'This idempotency key requires recovery before reuse.'], 409);
                }

                return response($record->response_payload['body'], $record->status_code)
                    ->withHeaders($record->response_headers ?? [])
                    ->header('X-Idempotent-Replay', 'true');
            }

            $response = $next($request);
            if ($response->isServerError()) {
                // Do not commit any writes made before a returned 5xx response.
                throw new \RuntimeException('Request failed before the idempotent transaction completed.');
            }
            IdempotencyRecord::create([
                'tenant_id' => $tenantId,
                'key' => $key,
                'request_path' => $request->path(),
                'request_hash' => $hash,
                'status' => 'completed',
                'status_code' => $response->getStatusCode(),
                'response_headers' => ['Content-Type' => $response->headers->get('Content-Type', 'application/json')],
                'response_payload' => ['body' => $response->getContent()],
                'expires_at' => now()->addDay(),
            ]);

            return $response;
        });
    }
}
