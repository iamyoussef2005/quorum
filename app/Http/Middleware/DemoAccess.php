<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Demo\DemoWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class DemoAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('ledger.demo_enabled') && app()->environment(['local', 'testing']), 404);
        $tenant = app(DemoWorkspace::class)->forSession($request);
        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('tenant_id', $tenant->id);

        return DB::transaction(function () use ($tenant, $request, $next) {
            $tenant->newQuery()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            return $next($request);
        });
    }
}
