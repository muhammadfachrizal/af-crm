<div class="crm-content">
    <x-mary-header title="Tenant" subtitle="Perusahaan pelanggan (multi tenant)" progress-indicator>
        <x-slot:middle class="!justify-end">
            <x-mary-input placeholder="Cari nama / kode..." wire:model.live.debounce="search" icon="o-magnifying-glass" clearable />
        </x-slot:middle>
        <x-slot:actions>
            <x-mary-button label="Dashboard" icon="o-chart-bar" link="{{ url(route('laravel-crm.tenants.dashboard')) }}" class="btn-sm" responsive />
            <x-mary-button label="Tambah Tenant" icon="o-plus" class="btn-primary btn-sm text-white" wire:click="openCreate" responsive />
        </x-slot:actions>
    </x-mary-header>

    @if($createdInfo)
        <x-mary-alert icon="o-check-circle" class="alert-success mb-4" dismissible>
            {{ $createdInfo }} <span class="font-semibold">(catat password ini, tidak ditampilkan lagi)</span>
        </x-mary-alert>
    @endif

    <x-mary-card shadow>
        <x-mary-table :headers="$headers" :rows="$tenants" with-pagination class="whitespace-nowrap">
            @scope('cell_status_label', $tenant)
                @if($tenant->status_label === 'Aktif')
                    <x-mary-badge value="Aktif" class="badge-success text-white" />
                @elseif($tenant->status_label === 'Kedaluwarsa')
                    <x-mary-badge value="Kedaluwarsa" class="badge-warning text-white" />
                @else
                    <x-mary-badge value="Nonaktif" class="badge-error text-white" />
                @endif
            @endscope

            @scope('cell_expires_at', $tenant)
                {{ $tenant->expires_at ? $tenant->expires_at->format('d M Y') : '-' }}
            @endscope

            @scope('cell_actions', $tenant)
                <div class="flex flex-wrap gap-1 justify-end">
                    <x-mary-button icon="o-arrow-right-end-on-rectangle" class="btn-ghost btn-sm" tooltip="Bekerja sebagai tenant ini" wire:click="enter({{ $tenant->id }})" />
                    <x-mary-button icon="o-users" class="btn-ghost btn-sm" tooltip="User tenant (login sebagai, reset password)" wire:click="openUsers({{ $tenant->id }})" />
                    <x-mary-button icon="o-circle-stack" class="btn-ghost btn-sm" tooltip="Generate data default" wire:click="openDefaults({{ $tenant->id }})" />
                    <x-mary-button icon="o-circle-stack" class="btn-ghost btn-sm" tooltip="Kelola data" link="{{ url(route('laravel-crm.tenant-data.show', $tenant->id)) }}" />
                    <x-mary-button icon="o-squares-2x2" class="btn-ghost btn-sm" tooltip="Akses modul" wire:click="openModules({{ $tenant->id }})" />
                    <x-mary-button icon="o-key" class="btn-ghost btn-sm" tooltip="Sinkronkan role dari template" wire:click="syncRoles({{ $tenant->id }})" wire:confirm="Tambahkan role & permission yang kurang dari tenant template? (tidak ada yang dihapus)" />
                    <x-mary-button icon="o-pencil" class="btn-ghost btn-sm" tooltip="Ubah" wire:click="openEdit({{ $tenant->id }})" />
                    <x-mary-button :icon="$tenant->status === 'active' ? 'o-no-symbol' : 'o-check-circle'" class="btn-ghost btn-sm"
                                   :tooltip="$tenant->status === 'active' ? 'Nonaktifkan' : 'Aktifkan'"
                                   wire:click="toggleStatus({{ $tenant->id }})"
                                   wire:confirm="Ubah status tenant ini?" />
                </div>
            @endscope
        </x-mary-table>
    </x-mary-card>

    <x-mary-drawer wire:model="showForm" :title="$editingId ? 'Ubah Tenant' : 'Tambah Tenant'" right separator with-close-button class="w-11/12 lg:w-1/3">
        <x-mary-form wire:submit="save">
            <x-mary-input label="Nama perusahaan" wire:model="name" />
            <x-mary-input label="Kode" wire:model="code" hint="Kosongkan = dibuat otomatis dari nama" />
            <div class="grid grid-cols-2 gap-3">
                <x-mary-input label="Email" wire:model="email" />
                <x-mary-input label="Telepon" wire:model="phone" />
            </div>
            <x-mary-textarea label="Alamat" wire:model="address" rows="2" />
            <x-mary-select label="Status" wire:model="status" :options="[['id' => 'active', 'name' => 'Aktif'], ['id' => 'suspended', 'name' => 'Nonaktif']]" />
            <div class="grid grid-cols-2 gap-3">
                <x-mary-input type="date" label="Mulai" wire:model="starts_at" />
                <x-mary-input type="date" label="Kedaluwarsa" wire:model="expires_at" />
            </div>
            <x-mary-input type="number" label="Batas jumlah user" wire:model="max_users" hint="Kosongkan = tanpa batas" />
            <x-mary-select label="Zona waktu" wire:model="timezone" :options="[['id' => 'Asia/Jakarta', 'name' => 'WIB (Asia/Jakarta)'], ['id' => 'Asia/Makassar', 'name' => 'WITA (Asia/Makassar)'], ['id' => 'Asia/Jayapura', 'name' => 'WIT (Asia/Jayapura)']]" />
            <x-mary-toggle label="Absensi wajib dalam radius Lokasi Kerja" wire:model="attendance_enforce_radius" />
            <x-mary-toggle label="Blokir lokasi palsu (fake GPS)" wire:model="block_mock_location" />
            <x-mary-toggle label="Kunci akun ke satu perangkat" wire:model="bind_device" />
            <x-mary-input label="Tautan aplikasi HRIS (pengajuan)" wire:model="hris_app_url" hint="Link Play Store / App Link / web HRIS. Dibuka dari menu Pengajuan di mobile CRM." />
            <x-mary-input type="number" label="Alarm pengingat absen (menit sebelum jam masuk/pulang)" wire:model="attendance_reminder_minutes" hint="0 = tanpa alarm" />

            @if(! $editingId)
                <hr class="my-2">
                <x-mary-select label="Salin data default dari tenant" wire:model="template_id" :options="$templates" option-label="name" option-value="id" hint="Tenant yang datanya dijadikan contoh" />
                <div>
                    <div class="text-sm font-semibold mb-2">Data default (opsional, centang yang dibutuhkan)</div>
                    <div class="grid gap-2">
                        @foreach(\VentureDrake\LaravelCrm\Support\TenantProvisioner::GROUPS as $key => $g)
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" class="checkbox checkbox-sm mt-0.5" value="{{ $key }}" wire:model="groups">
                                <span>
                                    <span class="text-sm font-medium">{{ $g['label'] }}</span>
                                    @if($g['hint'])<span class="block text-xs opacity-60">{{ $g['hint'] }}</span>@endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <div class="text-xs opacity-60 mt-2">Tanpa centang = tenant kosong. Bisa dibuat kapan saja lewat tombol "Generate data default".</div>
                </div>
                <x-mary-toggle label="Buat akun admin awal" wire:model.live="create_admin" />
                @if($create_admin)
                    <x-mary-input label="Nama admin" wire:model="admin_name" />
                    <x-mary-input label="Email admin" wire:model="admin_email" />
                    <x-mary-input label="Password admin" wire:model="admin_password" />
                @endif
            @endif

            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showForm = false" />
                <x-mary-button label="Simpan" class="btn-primary text-white" type="submit" spinner="save" />
            </x-slot:actions>
        </x-mary-form>
    </x-mary-drawer>

    <x-mary-drawer wire:model="showModules" title="Akses modul" right separator with-close-button class="w-11/12 lg:w-1/3">
        <div class="grid gap-2">
            @foreach(\VentureDrake\LaravelCrm\Support\TenantModules::ALL as $key => [$label])
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" class="checkbox checkbox-sm" value="{{ $key }}" wire:model="moduleSelection">
                    <span class="text-sm">{{ $label }}</span>
                </label>
            @endforeach
            <hr class="my-2">
            <x-mary-button label="Beri role Admin semua izin CRM" icon="o-shield-check" class="btn-sm" wire:click="grantAdmin" spinner="grantAdmin" />
        </div>
        <x-slot:actions>
            <x-mary-button label="Batal" @click="$wire.showModules = false" />
            <x-mary-button label="Simpan" class="btn-primary text-white" wire:click="saveModules" spinner="saveModules" />
        </x-slot:actions>
    </x-mary-drawer>

    {{-- DATA DEFAULT untuk tenant yang sudah ada --}}
    <x-mary-drawer wire:model="showDefaults" title="Generate data default" subtitle="{{ $defaultsTenantName }}" right separator with-close-button class="w-11/12 lg:w-1/3">
        <div class="grid gap-3">
            <x-mary-select label="Salin dari tenant" wire:model="defaultsTemplateId" :options="$templates" option-label="name" option-value="id" />
            <div class="grid gap-2">
                @foreach(\VentureDrake\LaravelCrm\Support\TenantProvisioner::GROUPS as $key => $g)
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" class="checkbox checkbox-sm mt-0.5" value="{{ $key }}" wire:model="defaultsGroups">
                        <span>
                            <span class="text-sm font-medium">{{ $g['label'] }}</span>
                            @if($g['hint'])<span class="block text-xs opacity-60">{{ $g['hint'] }}</span>@endif
                        </span>
                    </label>
                @endforeach
            </div>
            <div class="text-xs opacity-60">Aman diulang: grup yang sudah berisi data di tenant ini dilewati, tidak digandakan.</div>

            @if($defaultsReport)
                <div class="rounded-box border border-base-300 p-3 text-sm grid gap-1">
                    @foreach($defaultsReport as $key => $r)
                        <div class="flex justify-between gap-3">
                            <span>{{ \VentureDrake\LaravelCrm\Support\TenantProvisioner::GROUPS[$key]['label'] ?? $key }}</span>
                            <span class="opacity-70">
                                @switch($r['status'])
                                    @case('created') dibuat ({{ $r['count'] }}) @break
                                    @case('skipped') dilewati, sudah ada @break
                                    @case('empty-template') template kosong @break
                                    @default tidak ada template
                                @endswitch
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        <x-slot:actions>
            <x-mary-button label="Tutup" @click="$wire.showDefaults = false" />
            <x-mary-button label="Generate" icon="o-sparkles" class="btn-primary text-white" wire:click="generateDefaults" spinner="generateDefaults" />
        </x-slot:actions>
    </x-mary-drawer>

    {{-- USER TENANT --}}
    <x-mary-drawer wire:model="showUsers" title="User tenant" subtitle="{{ $usersTenantName }}" right separator with-close-button class="w-11/12 lg:w-1/2">
        @if($resetInfo)
            <x-mary-alert icon="o-key" class="alert-success mb-3" dismissible wire:click="$set('resetInfo', null)">
                {{ $resetInfo }} <span class="font-semibold">(catat, tidak ditampilkan lagi)</span>
            </x-mary-alert>
        @endif

        <div class="grid gap-3">
            @forelse($tenantUsers as $u)
                <div class="rounded-box border border-base-300 p-3">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold truncate">{{ $u->name }}</div>
                            <div class="text-xs opacity-70 truncate">{{ $u->email }}</div>
                            <div class="text-xs mt-1">
                                @if($u->role_names) <span class="badge badge-ghost badge-sm">{{ $u->role_names }}</span> @endif
                                @if(! $u->crm_access) <span class="badge badge-error badge-sm text-white">Tanpa akses CRM</span> @endif
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <form method="POST" action="{{ url(route('laravel-crm.tenants.impersonate.start', $u->id)) }}"
                                  onsubmit="return confirm(@js('Login sebagai '.$u->name.'? Semua tindakan tercatat di audit log.'))">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary text-white">Login sebagai</button>
                            </form>
                            <x-mary-button icon="o-lock-closed" class="btn-sm btn-ghost" tooltip="Atur password sendiri"
                                           x-on:click="let p = prompt(@js('Password baru untuk '.$u->name.' (minimal 8 karakter):')); if (p) $wire.setPassword({{ $u->id }}, p)" />
                            <x-mary-button icon="o-key" class="btn-sm btn-ghost" tooltip="Reset password"
                                           wire:click="resetPassword({{ $u->id }})" wire:confirm="Buat password baru untuk user ini?" />
                            <x-mary-button :icon="$u->crm_access ? 'o-no-symbol' : 'o-check-circle'" class="btn-sm btn-ghost"
                                           :tooltip="$u->crm_access ? 'Cabut akses CRM' : 'Beri akses CRM'" wire:click="toggleCrmAccess({{ $u->id }})" />
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-sm opacity-60">Belum ada user di tenant ini.</div>
            @endforelse
        </div>
    </x-mary-drawer>
</div>
