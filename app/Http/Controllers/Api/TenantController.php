<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domains\Ledger\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'webhook_url' => ['nullable', 'url:https', 'max:2048'],
        ]);

        $result = Tenant::createWithApiKey(
            name: $validated['name'],
            webhookUrl: $validated['webhook_url'] ?? null
        );

        return response()->json([
            'message' => 'Tenant registered successfully. Save your API key now; it cannot be retrieved again.',
            'tenant' => $result['tenant'],
            'api_key' => $result['plain_api_key'],
            'webhook_secret' => $result['webhook_secret'],
        ], 201);
    }
}
