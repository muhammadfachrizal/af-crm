<?php

namespace VentureDrake\LaravelCrm\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Memuat user login sejak awal di semua request web, termasuk request update Livewire.
 * Tanpa ini CurrentTenant menganggap "tamu": aksi super admin ditolak 403 dan filter tenant tidak jalan.
 */
class ResolveAuthUser
{
    public function handle(Request $request, Closure $next)
    {
        auth()->check();

        return $next($request);
    }
}
