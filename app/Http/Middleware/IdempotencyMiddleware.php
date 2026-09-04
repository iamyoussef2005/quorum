<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Ledger\Models\IdempotencyRecord;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $idempotencyKey = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');

        if (! $idempotencyKey || ! $request->isMethodSafe() === false) {
            return $next($request);
        }

        $tenantId = $request->attributes->get('tenant_id');
        $payloadHash = hash('sha256', $request->getContent());

        // Check or reserve idempotency key atomically
        $record = DB::transaction(function () use ($tenantId, $idempotencyKey, $request, $payloadHash) {
            $existing = IdempotencyRecord::query()
                ->where('tenant_id', $tenantId)
                ->where('key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return IdempotencyRecord::create([
                'tenant_id' => $tenantId,
                'key' => $idempotencyKey,
                'request_path' => $request->path(),
                'request_hash' => $payloadHash,
                'status' => 'processing',
                'locked_until' => now()->addMinutes(2),
                'expires_at' => now()->addDays(1),
            ]);
        });

        if ($record->status === 'completed') {
            if ($record->request_hash !== $payloadHash) {
                return response()->json([
                    'error' => 'Idempotency key was previously used with a different request payload.',
                ], 422);
            }

            return response()->json($record->response_payload, $record->status_code, [
                'X-Idempotent-Replay' => 'true',
            ]);
        }

        if ($record->status === 'processing' && $record->wasRecentlyCreated === false) {
            return response()->json([
                'error' => 'A concurrent request with this idempotency key is already in progress.',
            ], 409);
        }

        /** @var Response $response */
        $response = $next($request);

        // On successful completion, update idempotency record
        if ($response->isSuccessful() || $response->isClientError()) {
            $content = $response instanceof JsonResponse
                ? $response->getData(true)
                : json_decode($response->getContent() ?: '{}', true);

            $record->update([
                'status' => 'completed',
                'status_code' => $response->getStatusCode(),
                'response_payload' => $content,
            ]);
        } else {
            // In case of 500 error, release the lock so client can retry
            $record->delete();
        }

        return $response;
    }
}
