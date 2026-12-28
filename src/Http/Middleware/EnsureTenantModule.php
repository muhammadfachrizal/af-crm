<?php

namespace VentureDrake\LaravelCrm\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Support\TenantModules;

class EnsureTenantModule
{
    public function handle(Request $request, Closure $next)
    {
        $name = (string) $request->route()?->getName();

        if (str_starts_with($name, 'laravel-crm.')) {
            // API: user dari token Sanctum harus termuat dulu agar tenant diketahui
            if ($request->bearerToken() && ! auth()->hasUser()) {
                try {
                    if ($user = auth('sanctum')->user()) {
                        auth()->setUser($user);
                    }
                } catch (\InvalidArgumentException $e) {
                    // guard sanctum tidak ada
                }
            }

            abort_unless(TenantModules::enabled(TenantModules::moduleFor(Str::after($name, 'laravel-crm.'))), 403, 'Modul ini tidak aktif untuk perusahaan Anda.');
        }

        return $next($request);
    }
}
