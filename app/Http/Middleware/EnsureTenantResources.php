<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Ledger\Models\Account;
use App\Domains\Ledger\Models\Hold;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantResources
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->attributes->get('tenant_id');
        abort_unless($tenantId, 401);

        foreach (['account' => Account::class, 'hold' => Hold::class] as $parameter => $model) {
            $value = $request->route($parameter);
            if ($value !== null) {
                $id = $value instanceof $model ? $value->getKey() : $value;
                abort_unless($model::where('tenant_id', $tenantId)->whereKey($id)->exists(), 404);
            }
        }

        return $next($request);
    }
}
