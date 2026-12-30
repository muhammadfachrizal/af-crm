<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use VentureDrake\LaravelCrm\Models\Tenant;

/** Penghapusan data PERMANEN per tenant. File unggahan di disk tidak ikut dihapus. */
class TenantPurger
{
    /** Tabel master/konfigurasi (tanpa prefix). */
    protected const CONFIG = [
        'settings', 'address_types', 'contact_types', 'organization_types', 'industries', 'lead_statuses', 'lead_sources',
        'tax_rates', 'pipeline_stage_probabilities', 'pipelines', 'pipeline_stages', 'labels', 'holidays', 'email_templates',
        'sms_templates', 'shifts', 'work_locations', 'chat_widgets', 'approval_rules', 'automation_rules', 'commission_plans',
        'fields', 'field_groups', 'field_models', 'field_options', 'teams', 'product_categories', 'product_attributes',
        'feature_statuses', 'chat_quick_replies',
    ];

    /**
     * @param  string  $mode  business = transaksi, kontak & produk | master = business + konfigurasi | total = semuanya termasuk user
     */
    public function purge(Tenant $tenant, string $mode): int
    {
        abort_unless(in_array($mode, ['business', 'master', 'total'], true), 422);

        $prefix = config('laravel-crm.db_table_prefix', 'crm_');
        $rolesTable = config('permission.table_names.roles', 'roles');
        $config = array_map(fn ($n) => $prefix.$n, self::CONFIG);
        $count = 0;

        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($tenant, $mode, $config, $rolesTable, &$count) {
                foreach (TenantTables::all() as $table) {
                    if ($table === 'users' || $table === $rolesTable || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_id')) {
                        continue;
                    }

                    if (in_array($table, $config, true)) {
                        // pengaturan umum hanya dibuang saat hapus total
                        if ($mode === 'business' || ($mode === 'master' && str_ends_with($table, 'settings'))) {
                            continue;
                        }
                    }

                    $count += DB::table($table)->where('tenant_id', $tenant->id)->delete();
                }

                DB::table('crm_sample_records')->where('tenant_id', $tenant->id)->delete();

                if ($mode !== 'total') {
                    return;
                }

                $userModel = config('auth.providers.users.model');
                $userIds = DB::table('users')->where('tenant_id', $tenant->id)
                    ->when(Schema::hasColumn('users', 'is_super_admin'), fn ($q) => $q->where(fn ($w) => $w->whereNull('is_super_admin')->orWhere('is_super_admin', false)))
                    ->pluck('id');
                $morph = (new $userModel)->getMorphClass();
                $morphKey = config('permission.column_names.model_morph_key') ?? 'model_id';

                DB::table(config('permission.table_names.model_has_roles'))->where('model_type', $morph)->whereIn($morphKey, $userIds)->delete();

                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')->where('tokenable_type', $morph)->whereIn('tokenable_id', $userIds)->delete();
                }

                $count += DB::table('users')->whereIn('id', $userIds)->delete();

                if (Schema::hasColumn($rolesTable, 'tenant_id')) {
                    $roleIds = DB::table($rolesTable)->where('tenant_id', $tenant->id)->pluck('id');
                    DB::table(config('permission.table_names.role_has_permissions'))->whereIn(config('permission.column_names.role_pivot_key') ?? 'role_id', $roleIds)->delete();
                    DB::table($rolesTable)->whereIn('id', $roleIds)->delete();
                }

                $tenant->forceDelete();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $count;
    }
}
