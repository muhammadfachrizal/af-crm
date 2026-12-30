<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\Schema;
use VentureDrake\LaravelCrm\Models\Tenant;

class Demo
{
    /** Apakah request ini berjalan di tenant demo? */
    public static function active(): bool
    {
        return static::isDemo(CurrentTenant::id());
    }

    public static function isDemo(?int $tenantId): bool
    {
        static $hasColumn;
        $hasColumn ??= Schema::hasColumn('crm_tenants', 'is_demo');

        return $hasColumn && $tenantId && (bool) Tenant::find($tenantId)?->is_demo;
    }
}
