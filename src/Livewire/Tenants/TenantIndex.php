<?php

namespace VentureDrake\LaravelCrm\Livewire\Tenants;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;
use VentureDrake\LaravelCrm\Models\Tenant;
use VentureDrake\LaravelCrm\Support\CurrentTenant;
use VentureDrake\LaravelCrm\Support\TenantAuditLog;
use VentureDrake\LaravelCrm\Support\TenantProvisioner;

class TenantIndex extends Component
{
    use Toast, WithPagination;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $address = null;

    public string $status = 'active';

    public ?string $starts_at = null;

    public ?string $expires_at = null;

    public $max_users = null;

    public bool $attendance_enforce_radius = false;

    public string $timezone = 'Asia/Jakarta';

    public bool $block_mock_location = true;

    public bool $bind_device = false;

    public $attendance_reminder_minutes = 15;

    public ?string $hris_app_url = null;

    // Admin awal (hanya saat membuat tenant)
    public bool $create_admin = true;

    public string $admin_name = '';

    public string $admin_email = '';

    public string $admin_password = '';

    public int $template_id = 1;

    public ?string $createdInfo = null;

    /** Grup data default yang dicentang saat membuat tenant (opsional). */
    public array $groups = [];

    // --- Generate data default untuk tenant yang sudah ada ---
    public bool $showDefaults = false;

    public ?int $defaultsTenantId = null;

    public ?string $defaultsTenantName = null;

    public array $defaultsGroups = [];

    public $defaultsTemplateId = null;

    public array $defaultsReport = [];

    // --- Daftar user tenant (login sebagai, reset password, akses CRM) ---
    public bool $showUsers = false;

    public ?int $usersTenantId = null;

    public ?string $usersTenantName = null;

    public ?string $resetInfo = null;

    // --- Akses modul per tenant ---
    public bool $showModules = false;

    public ?int $modulesTenantId = null;

    public array $moduleSelection = [];

    public function openModules(int $id): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $t = Tenant::findOrFail($id);
        $this->modulesTenantId = $t->id;
        $this->moduleSelection = $t->modules ?? array_keys(\VentureDrake\LaravelCrm\Support\TenantModules::ALL);
        $this->showModules = true;
    }

    public function saveModules(TenantProvisioner $provisioner): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $all = array_keys(\VentureDrake\LaravelCrm\Support\TenantModules::ALL);
        $chosen = array_values(array_intersect($all, $this->moduleSelection));

        $tenant = Tenant::findOrFail($this->modulesTenantId);
        $tenant->forceFill(['modules' => count($chosen) === count($all) ? null : $chosen])->save();

        TenantAuditLog::record('tenant.modules', $tenant->id, ['modules' => $chosen]);
        $this->showModules = false;
        $this->success('Akses modul disimpan.');
    }

    public function grantAdmin(TenantProvisioner $provisioner): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $count = $provisioner->grantFullAccess((int) $this->modulesTenantId);

        TenantAuditLog::record('tenant.admin.full_access', $this->modulesTenantId);
        $this->success("Role Admin tenant ini sekarang punya {$count} izin CRM.");
    }

    public function mount(): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function headers(): array
    {
        return [
            ['key' => 'name', 'label' => 'Tenant'],
            ['key' => 'code', 'label' => 'Kode'],
            ['key' => 'status_label', 'label' => 'Status', 'sortable' => false],
            ['key' => 'expires_at', 'label' => 'Kedaluwarsa', 'sortable' => false],
            ['key' => 'users_count', 'label' => 'User', 'sortable' => false],
            ['key' => 'actions', 'label' => '', 'sortable' => false],
        ];
    }

    protected function resetForm(): void
    {
        $this->reset([
            'editingId', 'name', 'code', 'email', 'phone', 'address', 'starts_at', 'expires_at', 'max_users', 'hris_app_url',
            'admin_name', 'admin_email', 'admin_password', 'createdInfo',
        ]);
        $this->status = 'active';
        $this->attendance_enforce_radius = false;
        $this->timezone = 'Asia/Jakarta';
        $this->block_mock_location = true;
        $this->bind_device = false;
        $this->attendance_reminder_minutes = 15;
        $this->create_admin = true;
        $this->template_id = (int) (Tenant::orderBy('id')->value('id') ?? 1);
        $this->groups = array_keys(TenantProvisioner::GROUPS);
        $this->resetValidation();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->admin_password = Str::random(10);
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->resetForm();
        $t = Tenant::findOrFail($id);

        $this->editingId = $t->id;
        $this->name = $t->name;
        $this->code = $t->code;
        $this->email = $t->email;
        $this->phone = $t->phone;
        $this->address = $t->address;
        $this->status = $t->status;
        $this->starts_at = $t->starts_at?->format('Y-m-d');
        $this->expires_at = $t->expires_at?->format('Y-m-d');
        $this->max_users = $t->max_users;
        $this->attendance_enforce_radius = (bool) $t->attendance_enforce_radius;
        $this->timezone = $t->timezone ?: 'Asia/Jakarta';
        $this->block_mock_location = (bool) $t->block_mock_location;
        $this->bind_device = (bool) $t->bind_device;
        $this->attendance_reminder_minutes = $t->attendance_reminder_minutes ?? 15;
        $this->hris_app_url = $t->hris_app_url;
        $this->showForm = true;
    }

    public function save(TenantProvisioner $provisioner): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', 'unique:crm_tenants,code'.($this->editingId ? ','.$this->editingId : '')],
            'email' => ['nullable', 'email'],
            'status' => ['required', 'in:active,suspended'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'timezone' => ['required', 'timezone'],
            'attendance_reminder_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'hris_app_url' => ['nullable', 'string', 'max:500'],
        ];

        if (! $this->editingId && $this->create_admin) {
            $rules['admin_email'] = ['required', 'email', 'unique:users,email'];
            $rules['admin_password'] = ['required', 'string', 'min:8'];
        }

        $this->validate($rules);

        $data = [
            'name' => $this->name,
            'code' => $this->code ?: null,
            'email' => $this->email ?: null,
            'phone' => $this->phone ?: null,
            'address' => $this->address ?: null,
            'status' => $this->status,
            'starts_at' => $this->starts_at ?: null,
            'expires_at' => $this->expires_at ?: null,
            'max_users' => $this->max_users ?: null,
            'attendance_enforce_radius' => $this->attendance_enforce_radius,
            'timezone' => $this->timezone,
            'block_mock_location' => $this->block_mock_location,
            'bind_device' => $this->bind_device,
            'attendance_reminder_minutes' => (int) $this->attendance_reminder_minutes,
            'hris_app_url' => $this->hris_app_url ?: null,
        ];

        if ($this->editingId) {
            $t = Tenant::findOrFail($this->editingId);
            $data['code'] = strtoupper($data['code'] ?? $t->code);
            $t->update($data);
            TenantAuditLog::record('tenant.updated', $t->id, ['name' => $t->name]);
            $this->success('Tenant diperbarui.');
            $this->showForm = false;

            return;
        }

        [$tenant, $user] = $provisioner->createTenant(
            $data,
            $this->create_admin ? [
                'name' => $this->admin_name,
                'email' => $this->admin_email,
                'password' => $this->admin_password,
            ] : null,
            $this->template_id,
            array_values(array_intersect($this->groups, array_keys(TenantProvisioner::GROUPS)))
        );

        TenantAuditLog::record('tenant.created', $tenant->id, ['name' => $tenant->name]);

        $this->createdInfo = $user
            ? "Tenant {$tenant->name} dibuat. Login admin: {$user->email} / {$this->admin_password}"
            : "Tenant {$tenant->name} dibuat.";

        $this->success('Tenant dibuat.');
        $this->showForm = false;
    }

    /** Super admin bekerja di tenant ini: semua data & data baru memakai tenant tsb. */
    public function enter(int $id)
    {
        $t = Tenant::findOrFail($id);
        session(['acting_tenant_id' => $t->id]);
        TenantAuditLog::record('tenant.enter', $t->id);

        return redirect()->route('laravel-crm.dashboard');
    }

    // ------------------------------------------------------------------ data default

    public function openDefaults(int $id): void
    {
        $t = Tenant::findOrFail($id);

        $this->defaultsTenantId = $t->id;
        $this->defaultsTenantName = $t->name;
        $this->defaultsGroups = [];
        $this->defaultsReport = [];
        $this->defaultsTemplateId = app(TenantProvisioner::class)->defaultTemplateId($t->id);
        $this->showDefaults = true;
    }

    public function generateDefaults(TenantProvisioner $provisioner): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $groups = array_values(array_intersect($this->defaultsGroups, array_keys(TenantProvisioner::GROUPS)));

        if (! $this->defaultsTenantId || empty($groups)) {
            $this->warning('Pilih minimal satu grup data.');

            return;
        }

        $this->defaultsReport = $provisioner->generate($this->defaultsTenantId, $groups, $this->defaultsTemplateId ? (int) $this->defaultsTemplateId : null);

        TenantAuditLog::record('tenant.defaults', $this->defaultsTenantId, ['groups' => $groups, 'result' => $this->defaultsReport]);
        $this->success('Selesai. Lihat ringkasan di bawah.');
    }

    public function syncRoles(int $id, TenantProvisioner $provisioner): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $from = $provisioner->defaultTemplateId($id);

        if (! $from) {
            $this->warning('Tidak ada tenant template.');

            return;
        }

        $r = CurrentTenant::withoutTenancy(fn () => $provisioner->syncRoles($from, $id));
        TenantAuditLog::record('tenant.roles.sync', $id, $r);
        $this->success("Role disinkronkan: {$r['created']} role baru, {$r['permissions_added']} permission ditambahkan.");
    }

    // ------------------------------------------------------------------ user tenant

    protected function userModel(): string
    {
        return config('auth.providers.users.model');
    }

    protected function tenantUser(int $userId)
    {
        $user = CurrentTenant::withoutTenancy(fn () => $this->userModel()::withoutGlobalScopes()->find($userId));

        abort_unless($user && (int) $user->tenant_id === (int) $this->usersTenantId && empty($user->is_super_admin), 404);

        return $user;
    }

    public function openUsers(int $id): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $t = Tenant::findOrFail($id);
        $this->usersTenantId = $t->id;
        $this->usersTenantName = $t->name;
        $this->resetInfo = null;
        $this->showUsers = true;
    }

    public function tenantUsers()
    {
        if (! $this->usersTenantId) {
            return collect();
        }

        return CurrentTenant::runAs($this->usersTenantId, function () {
            return $this->userModel()::withoutGlobalScopes()
                ->where('tenant_id', $this->usersTenantId)
                ->orderBy('name')
                ->get()
                ->map(function ($u) {
                    try {
                        $u->role_names = $u->roles->pluck('name')->implode(', ');
                    } catch (\Throwable $e) {
                        $u->role_names = '';
                    }

                    return $u;
                });
        });
    }

    /** Login sebagai user tenant (impersonate). Kembali lewat tombol di banner. */
    public function impersonate(int $userId)
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $target = $this->tenantUser($userId);

        if ((int) $target->crm_access !== 1) {
            $this->error('User ini tidak punya akses CRM.');

            return;
        }

        if (! Tenant::find($target->tenant_id)?->isUsable()) {
            $this->error('Tenant sedang nonaktif atau sudah kedaluwarsa.');

            return;
        }

        TenantAuditLog::record('tenant.impersonate.start', $target->tenant_id, ['user_id' => $target->id, 'email' => $target->email]);

        $adminId = auth()->id();
        session()->forget('acting_tenant_id');
        session(['impersonator_id' => $adminId]);
        auth()->login($target);
        session()->regenerate();

        return redirect()->route('laravel-crm.dashboard');
    }

    /** Atur password user tenant ke nilai pilihan admin (min. 8 karakter). */
    public function setPassword(int $userId, $password): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $password = (string) $password;

        if (mb_strlen($password) < 8) {
            $this->warning('Password minimal 8 karakter.');

            return;
        }

        $user = $this->tenantUser($userId);
        $user->forceFill(['password' => Hash::make($password)])->save();

        TenantAuditLog::record('tenant.user.password_set', $user->tenant_id, ['user_id' => $user->id, 'email' => $user->email]);
        $this->success('Password '.$user->email.' diperbarui.');
    }

    public function resetPassword(int $userId): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $user = $this->tenantUser($userId);
        $plain = Str::random(10);
        $user->forceFill(['password' => Hash::make($plain)])->save();

        TenantAuditLog::record('tenant.user.password_reset', $user->tenant_id, ['user_id' => $user->id, 'email' => $user->email]);
        $this->resetInfo = "Password baru untuk {$user->email}: {$plain}";
    }

    public function toggleCrmAccess(int $userId): void
    {
        abort_unless(CurrentTenant::isSuperAdmin(), 403);

        $user = $this->tenantUser($userId);
        $user->forceFill(['crm_access' => $user->crm_access ? 0 : 1])->save();

        TenantAuditLog::record('tenant.user.access_'.($user->crm_access ? 'on' : 'off'), $user->tenant_id, ['user_id' => $user->id]);
        $this->success($user->crm_access ? 'Akses CRM diaktifkan.' : 'Akses CRM dicabut.');
    }

    public function toggleStatus(int $id): void
    {
        $t = Tenant::findOrFail($id);
        $t->update(['status' => $t->status === 'active' ? 'suspended' : 'active']);
        TenantAuditLog::record('tenant.'.$t->status, $t->id);
        $this->success($t->status === 'active' ? 'Tenant diaktifkan.' : 'Tenant dinonaktifkan.');
    }

    public function render()
    {
        $tenants = Tenant::query()
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('code', 'like', "%{$this->search}%")))
            ->orderBy('name')
            ->paginate(15);

        $counts = DB::table('users')
            ->whereIn('tenant_id', $tenants->pluck('id'))
            ->selectRaw('tenant_id, count(*) as c')
            ->groupBy('tenant_id')
            ->pluck('c', 'tenant_id');

        $tenants->getCollection()->transform(function ($t) use ($counts) {
            $t->users_count = ($counts[$t->id] ?? 0).($t->max_users ? ' / '.$t->max_users : '');
            $t->status_label = $t->isUsable() ? 'Aktif' : ($t->status === 'active' ? 'Kedaluwarsa' : 'Nonaktif');

            return $t;
        });

        return view('laravel-crm::livewire.tenants.tenant-index', [
            'tenants' => $tenants,
            'headers' => $this->headers(),
            'templates' => Tenant::orderBy('name')->get(['id', 'name']),
            'tenantUsers' => $this->showUsers ? $this->tenantUsers() : collect(),
        ]);
    }
}
