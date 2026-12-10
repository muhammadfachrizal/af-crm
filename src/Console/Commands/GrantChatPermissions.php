<?php

namespace VentureDrake\LaravelCrm\Console\Commands;

use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;
use VentureDrake\LaravelCrm\Support\CurrentTenant;

/**
 * Beri izin chat ("view crm chat", "reply crm chat") ke role yang sudah ada. Izin chat baru ditambahkan belakangan,
 * jadi role lama (mis. Manager/Sales) sering belum punya sehingga menu & halaman chat tidak muncul untuk mereka.
 *
 *   php artisan laravelcrm:grant-chat                    # semua role yang sudah boleh melihat leads
 *   php artisan laravelcrm:grant-chat --roles=Admin,Sales
 *   php artisan laravelcrm:grant-chat --all              # semua role
 */
class GrantChatPermissions extends Command
{
    protected $signature = 'laravelcrm:grant-chat {--roles= : Nama role dipisah koma} {--all : Semua role}';

    protected $description = 'Beri izin chat ke role CRM yang sudah ada';

    public function handle(): int
    {
        $permissionModel = config('permission.models.permission');
        $roleModel = config('permission.models.role');
        $names = array_filter(array_map('trim', explode(',', (string) $this->option('roles'))));

        $permissions = collect(['view crm chat', 'reply crm chat'])
            ->map(fn ($n) => $permissionModel::firstOrCreate(['name' => $n, 'crm_permission' => 1]));

        $count = 0;

        CurrentTenant::withoutTenancy(function () use ($roleModel, $permissions, $names, &$count) {
            foreach ($roleModel::withoutGlobalScopes()->get() as $role) {
                $eligible = $names
                    ? in_array($role->name, $names, true)
                    : ($this->option('all') || $role->permissions->contains('name', 'view crm leads'));

                if (! $eligible) {
                    continue;
                }

                $role->givePermissionTo($permissions->all());
                $count++;
                $this->line("  + {$role->name} (tenant ".($role->tenant_id ?? '-').')');
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info("Selesai: {$count} role diperbarui.");

        return self::SUCCESS;
    }
}
