<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Filter tenant untuk model User milik aplikasi host, dipasang dari package
 * sebagai global scope "crm_tenant" (tidak perlu mengubah app/Models/User.php).
 *
 * Yang tetap terlihat: user tenant aktif, diri sendiri, dan super admin
 * (supaya nama "dibuat oleh" pada data lama tidak kosong).
 */
class TenantUsers
{
    public const SCOPE = 'crm_tenant';

    protected static array $columns = [];

    public static function register(string $userClass): void
    {
        $userClass::addGlobalScope(self::SCOPE, function (Builder $query) {
            // Tamu (login, lupa password, portal) tidak difilter.
            if (! auth()->hasUser() && ! app()->runningInConsole()) {
                return;
            }

            $tenantId = CurrentTenant::id();
            $table = $query->getModel()->getTable();

            if ($tenantId === null || ! static::has($table, 'tenant_id')) {
                return;
            }

            $selfId = auth()->hasUser() ? auth()->id() : null;

            $query->where(function ($q) use ($table, $tenantId, $selfId) {
                $q->where($table.'.tenant_id', $tenantId);

                if ($selfId) {
                    $q->orWhere($table.'.id', $selfId);
                }

                if (static::has($table, 'is_super_admin')) {
                    $q->orWhere($table.'.is_super_admin', true);
                }
            });
        });

        // User baru otomatis milik tenant yang sedang aktif.
        $userClass::creating(function ($user) {
            $active = CurrentTenant::id();

            if (auth()->hasUser() && $active && Demo::isDemo($active)) {
                abort_if($user->newQueryWithoutScopes()->where('tenant_id', $active)->count() >= (int) config('laravel-crm.demo.max_users', 3), 403, 'Batas jumlah pengguna akun demo sudah tercapai.');
            }

            if (empty($user->tenant_id) && empty($user->is_super_admin)
                && ($tenantId = CurrentTenant::id())
                && static::has($user->getTable(), 'tenant_id')) {
                $user->tenant_id = $tenantId;
            }
        });
    }

    /** Boleh diakses / diajak chat oleh user yang sedang login? */
    public static function sameTenant($user): bool
    {
        $tenantId = CurrentTenant::id();

        if ($tenantId === null || ! static::has($user->getTable(), 'tenant_id')) {
            return true;
        }

        return (int) $user->getAttribute('tenant_id') === $tenantId
            || (int) $user->getKey() === (int) auth()->id();
    }

    /** Untuk query daftar kontak: super admin tenant lain tidak ikut ditawarkan. */
    public static function only(Builder $query): Builder
    {
        $tenantId = CurrentTenant::id();
        $table = $query->getModel()->getTable();

        if ($tenantId !== null && static::has($table, 'tenant_id')) {
            $query->where($table.'.tenant_id', $tenantId);
        }

        return $query;
    }

    protected static function has(string $table, string $column): bool
    {
        return static::$columns[$table.'.'.$column] ??= Schema::hasColumn($table, $column);
    }
}
