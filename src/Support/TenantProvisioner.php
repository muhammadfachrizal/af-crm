<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Menyalin data konfigurasi/lookup (settings, pipeline, stage, tipe alamat, dst.)
 * dari tenant template ke tenant baru, supaya tenant baru langsung bisa dipakai.
 */
class TenantProvisioner
{
    /** Urutan penting: pipelines sebelum stages, dst. [tabel => [kolom FK => tabel induk]] */
    protected array $tables = [
        'settings' => [],
        'address_types' => [],
        'contact_types' => [],
        'organization_types' => [],
        'industries' => [],
        'lead_statuses' => [],
        'lead_sources' => [],
        'tax_rates' => [],
        'pipeline_stage_probabilities' => [],
        'pipelines' => [],
        'pipeline_stages' => [
            'pipeline_id' => 'pipelines',
            'pipeline_stage_probability_id' => 'pipeline_stage_probabilities',
        ],
    ];

    /**
     * Buat tenant + salin default + (opsional) admin awal. Dipakai halaman web & command.
     *
     * @param  array  $data   name, code?, email?, phone?, address?, status?, starts_at?, expires_at?, max_users?, attendance_enforce_radius?
     * @param  array|null  $admin  name, email, password
     * @return array [Tenant, ?User]
     */
    public function createTenant(array $data, ?array $admin = null, int $templateId = 1, ?array $groups = null): array
    {
        $data['external_id'] = (string) Str::uuid();
        $data['code'] = strtoupper($data['code'] ?? '') ?: strtoupper(Str::slug($data['name'], ''));
        $data['status'] = $data['status'] ?? 'active';

        $tenant = \VentureDrake\LaravelCrm\Models\Tenant::create($data);

        // $groups = null -> perilaku lama (semua grup). [] = tenant kosong, tanpa data default.
        $this->generate($tenant->id, $groups ?? array_keys(self::GROUPS), $templateId);

        $user = null;

        if ($admin && ! empty($admin['email'])) {
            $userModel = config('auth.providers.users.model');

            $user = CurrentTenant::withoutTenancy(function () use ($userModel, $admin, $tenant) {
                $user = $userModel::create([
                    'name' => $admin['name'] ?: 'Admin '.$tenant->name,
                    'email' => $admin['email'],
                    'password' => $admin['password'],
                ]);
                $user->forceFill(['tenant_id' => $tenant->id, 'crm_access' => 1])->save();

                $this->grantFullAccess($tenant->id, [$user->getKey()]);

                return $user;
            });
        }

        return [$tenant, $user];
    }

    /**
     * Pastikan tenant punya role "Admin" berisi SEMUA izin CRM, lalu pasang ke user yang diberikan.
     * Tanpa $userIds: dipasang ke user yang sudah memegang role Admin tenant itu (izinnya saja yang dilengkapi).
     */
    public function grantFullAccess(int $tenantId, array $userIds = []): int
    {
        $names = config('permission.table_names');
        $roles = $names['roles'];
        $pivot = $names['role_has_permissions'];
        $modelRoles = $names['model_has_roles'];
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
        $morphKey = config('permission.column_names.model_morph_key') ?? 'model_id';
        $tenantColumn = Schema::hasColumn($roles, 'tenant_id');

        $query = DB::table($roles)->where('name', 'Admin')->where('guard_name', 'web')
            ->when($tenantColumn, fn ($q) => $q->where('tenant_id', $tenantId));

        $roleId = $query->value('id') ?: DB::table($roles)->insertGetId(array_filter([
            'name' => 'Admin', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            'tenant_id' => $tenantColumn ? $tenantId : null,
            'crm_role' => Schema::hasColumn($roles, 'crm_role') ? 1 : null,
        ], fn ($v) => $v !== null));

        $permissions = DB::table($names['permissions'])->where('guard_name', 'web')->where('name', 'like', '% crm %')->pluck('id');
        $have = DB::table($pivot)->where($roleKey, $roleId)->pluck('permission_id');

        foreach ($permissions->diff($have) as $permissionId) {
            DB::table($pivot)->insert([$roleKey => $roleId, 'permission_id' => $permissionId]);
        }

        $model = config('auth.providers.users.model');

        foreach ($userIds as $userId) {
            $row = [$roleKey => $roleId, $morphKey => $userId, 'model_type' => (new $model)->getMorphClass()];

            if (Schema::hasColumn($modelRoles, config('permission.column_names.team_foreign_key', 'team_id')) && config('permission.teams')) {
                continue; // mode teams: atur lewat menu Roles
            }

            if (! DB::table($modelRoles)->where($row)->exists()) {
                DB::table($modelRoles)->insert($row);
            }
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $permissions->count();
    }

    /**
     * Grup data default yang bisa dipilih (opsional) saat membuat tenant atau kapan saja sesudahnya.
     * 'tables' = tabel (tanpa prefix) yang disalin dari tenant template, urutannya penting (induk dulu).
     */
    public const GROUPS = [
        'roles' => ['label' => 'Role & permission', 'hint' => 'Salinan role (Admin, Manager, dst) beserta hak aksesnya'],
        'settings' => ['label' => 'Pengaturan umum', 'hint' => 'Mata uang, format, dan pengaturan CRM lain', 'tables' => ['settings']],
        'pipeline' => ['label' => 'Pipeline & tahapan', 'hint' => 'Pipeline, tahap, dan probabilitasnya', 'tables' => ['pipeline_stage_probabilities', 'pipelines', 'pipeline_stages']],
        'types' => ['label' => 'Tipe alamat, kontak & organisasi', 'hint' => '', 'tables' => ['address_types', 'contact_types', 'organization_types']],
        'industries' => ['label' => 'Industri', 'hint' => '', 'tables' => ['industries']],
        'leads' => ['label' => 'Status & sumber lead', 'hint' => '', 'tables' => ['lead_statuses', 'lead_sources']],
        'taxes' => ['label' => 'Pajak', 'hint' => 'Tarif pajak (mis. PPN)', 'tables' => ['tax_rates']],
        'labels' => ['label' => 'Label', 'hint' => '', 'tables' => ['labels']],
        'holidays' => ['label' => 'Hari libur', 'hint' => 'Untuk absensi dan shift', 'tables' => ['holidays']],
        'templates' => ['label' => 'Template email & SMS', 'hint' => '', 'tables' => ['email_templates', 'sms_templates']],
        'shift' => ['label' => 'Shift reguler (08:00-17:00, Senin-Jumat)', 'hint' => 'Dibuat bila tenant belum punya shift'],
    ];

    /** Tenant yang dipakai sebagai sumber salinan: tenant tertua selain target. */
    public function defaultTemplateId(int $exceptTenantId): ?int
    {
        return \VentureDrake\LaravelCrm\Models\Tenant::withTrashed()->where('id', '!=', $exceptTenantId)->orderBy('id')->value('id');
    }

    /**
     * Buat data default untuk tenant. AMAN diulang: grup yang sudah berisi data dilewati (tidak menggandakan).
     *
     * @param  string[]  $groups  kunci dari self::GROUPS
     * @return array<string, array{status: string, count: int}>  status: created | skipped | missing-template | empty-template
     */
    public function generate(int $tenantId, array $groups, ?int $templateId = null): array
    {
        $report = [];
        $templateId ??= $this->defaultTemplateId($tenantId);

        CurrentTenant::withoutTenancy(function () use ($tenantId, $groups, $templateId, &$report) {
            $prefix = config('laravel-crm.db_table_prefix', 'crm_');
            $idMap = [];

            foreach (self::GROUPS as $key => $def) {
                if (! in_array($key, $groups, true)) {
                    continue;
                }

                if ($key === 'shift') {
                    $has = \VentureDrake\LaravelCrm\Models\Shift::withoutGlobalScopes()->where('tenant_id', $tenantId)->exists();
                    if (! $has) {
                        \VentureDrake\LaravelCrm\Models\Shift::create([
                            'tenant_id' => $tenantId, 'name' => 'Shift Reguler', 'start_time' => '08:00', 'end_time' => '17:00',
                            'working_days' => [1, 2, 3, 4, 5], 'is_default' => true, 'is_active' => true,
                        ]);
                    }
                    $report[$key] = ['status' => $has ? 'skipped' : 'created', 'count' => $has ? 0 : 1];

                    continue;
                }

                if (! $templateId) {
                    $report[$key] = ['status' => 'missing-template', 'count' => 0];

                    continue;
                }

                if ($key === 'roles') {
                    $r = $this->syncRoles($templateId, $tenantId);
                    $report[$key] = ['status' => ($r['created'] + $r['permissions_added']) > 0 ? 'created' : 'skipped', 'count' => $r['created']];

                    continue;
                }

                // Salin tabel-tabel grup ini. Tabel yang sudah berisi di tenant tujuan dilewati.
                $count = 0;
                $skippedAll = true;

                foreach ($def['tables'] as $name) {
                    $table = $prefix.$name;

                    if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_id')) {
                        continue;
                    }

                    $hasSoft = Schema::hasColumn($table, 'deleted_at');
                    $exists = DB::table($table)->where('tenant_id', $tenantId)->when($hasSoft, fn ($q) => $q->whereNull('deleted_at'))->exists();

                    if ($exists) {
                        continue;
                    }

                    $skippedAll = false;
                    $fks = $this->tables[$name] ?? [];

                    foreach (DB::table($table)->where('tenant_id', $templateId)->when($hasSoft, fn ($q) => $q->whereNull('deleted_at'))->get() as $row) {
                        $data = (array) $row;
                        $oldId = $data['id'];
                        unset($data['id']);
                        $data['tenant_id'] = $tenantId;

                        if (array_key_exists('external_id', $data)) {
                            $data['external_id'] = (string) Str::uuid();
                        }

                        foreach ($fks as $col => $parent) {
                            if (! empty($data[$col]) && isset($idMap[$parent][$data[$col]])) {
                                $data[$col] = $idMap[$parent][$data[$col]];
                            }
                        }

                        $idMap[$name][$oldId] = DB::table($table)->insertGetId($data);
                        $count++;
                    }
                }

                $report[$key] = ['status' => $skippedAll ? 'skipped' : ($count > 0 ? 'created' : 'empty-template'), 'count' => $count];
            }
        });

        return $report;
    }

    /**
     * Samakan role tenant dengan tenant template: role yang belum ada dibuat, dan permission yang kurang
     * pada role bernama sama DITAMBAHKAN. Tidak ada yang dihapus (perubahan manual di tenant tetap aman).
     *
     * @return array{created: int, permissions_added: int}
     */
    public function syncRoles(int $fromTenantId, int $toTenantId): array
    {
        $rolesTable = config('permission.table_names.roles', 'roles');
        $pivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
        $out = ['created' => 0, 'permissions_added' => 0];

        if (! Schema::hasTable($rolesTable) || ! Schema::hasColumn($rolesTable, 'tenant_id')) {
            return $out;
        }

        $existing = DB::table($rolesTable)->where('tenant_id', $toTenantId)->get()->keyBy(fn ($r) => $r->name.'|'.($r->guard_name ?? ''));

        foreach (DB::table($rolesTable)->where('tenant_id', $fromTenantId)->get() as $row) {
            $data = (array) $row;
            $oldId = $data['id'];
            $key = $row->name.'|'.($row->guard_name ?? '');

            if (isset($existing[$key])) {
                $newId = $existing[$key]->id;
            } else {
                unset($data['id']);
                $data['tenant_id'] = $toTenantId;

                if (array_key_exists('external_id', $data)) {
                    $data['external_id'] = (string) Str::uuid();
                }

                $newId = DB::table($rolesTable)->insertGetId($data);
                $out['created']++;
            }

            $have = DB::table($pivot)->where($roleKey, $newId)->pluck('permission_id')->all();

            foreach (DB::table($pivot)->where($roleKey, $oldId)->pluck('permission_id') as $permId) {
                if (! in_array($permId, $have, true)) {
                    DB::table($pivot)->insert([$roleKey => $newId, 'permission_id' => $permId]);
                    $out['permissions_added']++;
                }
            }
        }

        return $out;
    }

    /** Salin role + permission-nya dari tenant template (nama role boleh sama antar tenant). */
    public function cloneRoles(int $fromTenantId, int $toTenantId): int
    {
        $rolesTable = config('permission.table_names.roles', 'roles');
        $pivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';

        if (! Schema::hasTable($rolesTable) || ! Schema::hasColumn($rolesTable, 'tenant_id')) {
            return 0;
        }

        $count = 0;

        foreach (DB::table($rolesTable)->where('tenant_id', $fromTenantId)->get() as $row) {
            $data = (array) $row;
            $oldId = $data['id'];
            unset($data['id']);
            $data['tenant_id'] = $toTenantId;

            if (array_key_exists('external_id', $data)) {
                $data['external_id'] = (string) Str::uuid();
            }

            $newId = DB::table($rolesTable)->insertGetId($data);

            foreach (DB::table($pivot)->where($roleKey, $oldId)->get() as $perm) {
                DB::table($pivot)->insert([$roleKey => $newId, 'permission_id' => $perm->permission_id]);
            }

            $count++;
        }

        return $count;
    }

    public function cloneDefaults(int $fromTenantId, int $toTenantId): array
    {
        $prefix = config('laravel-crm.db_table_prefix', 'crm_');
        $report = [];
        $idMap = []; // [tabel][idLama] = idBaru

        foreach ($this->tables as $name => $fks) {
            $table = $prefix.$name;

            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_id')) {
                continue;
            }

            $rows = DB::table($table)->where('tenant_id', $fromTenantId)->get();
            $count = 0;

            foreach ($rows as $row) {
                $data = (array) $row;
                $oldId = $data['id'];
                unset($data['id']);

                $data['tenant_id'] = $toTenantId;

                if (array_key_exists('external_id', $data)) {
                    $data['external_id'] = (string) Str::uuid();
                }

                foreach ($fks as $col => $parent) {
                    if (! empty($data[$col]) && isset($idMap[$parent][$data[$col]])) {
                        $data[$col] = $idMap[$parent][$data[$col]];
                    }
                }

                $idMap[$name][$oldId] = DB::table($table)->insertGetId($data);
                $count++;
            }

            $report[$name] = $count;
        }

        return $report;
    }
}
