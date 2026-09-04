<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Ledger\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantAuthenticationMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-Api-Key') ?? $request->bearerToken();

        if (! $apiKey) {
            return response()->json([
                'error' => 'Authentication required. Provide a valid X-Api-Key header or Bearer token.',
            ], 401);
        }

        $apiKeyHash = hash('sha256', $apiKey);

        $tenant = Tenant::query()
            ->where('api_key_hash', $apiKeyHash)
            ->where('is_active', true)
            ->first();

        if (! $tenant) {
            return response()->json([
                'error' => 'Invalid or deactivated API key.',
            ], 401);
        }

        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('tenant_id', $tenant->id);

        return $next($request);
    }
}
