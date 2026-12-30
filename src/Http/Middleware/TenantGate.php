<?php

namespace VentureDrake\LaravelCrm\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\Tenant;
use VentureDrake\LaravelCrm\Support\Demo;

/** Blokir tenant nonaktif/kedaluwarsa di web, dan batasi aksi berisiko untuk akun demo. */
class TenantGate
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();

        if (! $user || ! empty($user->is_super_admin) || empty($user->tenant_id)) {
            return $next($request);
        }

        $route = (string) $request->route()?->getName();

        if (str_contains($route, 'logout') || str_contains($route, 'impersonate') || str_contains($route, '.api.')) {
            return $next($request); // API ditangani EnsureTenantActive
        }

        $tenant = Tenant::find($user->tenant_id);

        if (! $tenant || ! $tenant->isUsable()) {
            return response()->view('laravel-crm::demo.expired', ['tenant' => $tenant], 403);
        }

        if ($tenant->is_demo) {
            $blocked = preg_match('/(\.send$|integration|monitors|users\.import|push-notifications|features|chat-widgets)/', $route);
            // unggah file ditolak, kecuali foto absensi & kunjungan
            $upload = count($request->allFiles()) > 0 && ! preg_match('/(attendance|visit)/', $route.' '.$request->path());

            abort_if($blocked || $upload, 403, 'Fitur ini tidak tersedia di akun demo.');
        }

        return $next($request);
    }
}
