<div class="crm-content">
    <x-mary-header title="Otomasi" subtitle="Aturan yang berjalan otomatis supaya tidak ada yang terlewat" separator progress-indicator>
        <x-slot:actions>
            @if($canManage)
                <x-mary-button label="Tambah aturan" icon="o-plus" class="btn-primary text-white" wire:click="create" />
            @endif
        </x-slot:actions>
    </x-mary-header>

    <x-mary-card shadow>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Nama</th><th>Jenis</th><th>Status</th><th>Terakhir jalan</th><th></th></tr></thead>
                <tbody>
                    @forelse($rules as $r)
                        <tr>
                            <td class="font-medium">{{ $r->name }}</td>
                            <td class="text-sm">{{ $r->type_label }}</td>
                            <td>
                                @if($canManage)
                                    <input type="checkbox" class="toggle toggle-sm toggle-success" @checked($r->is_active) wire:click="toggle({{ $r->id }})">
                                @else
                                    <span class="badge badge-sm {{ $r->is_active ? 'badge-success text-white' : 'badge-ghost' }}">{{ $r->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                @endif
                            </td>
                            <td class="text-xs opacity-70">{{ $r->last_run_at?->diffForHumans() ?? '-' }}</td>
                            <td>
                                @if($canManage)
                                    <div class="flex flex-wrap gap-1 justify-end">
                                        <x-mary-button icon="o-pencil" class="btn-ghost btn-sm" wire:click="edit({{ $r->id }})" />
                                        <x-mary-button icon="o-trash" class="btn-ghost btn-sm" wire:click="delete({{ $r->id }})" wire:confirm="Hapus aturan ini?" />
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="opacity-60">Belum ada aturan. Klik "Tambah aturan".</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="text-xs opacity-60 mt-3">Aturan terjadwal (lead tidak tersentuh, invoice jatuh tempo) diperiksa setiap pagi pukul 08:00 dan butuh scheduler Laravel aktif (<code>php artisan schedule:run</code>).</div>
    </x-mary-card>

    <x-mary-drawer wire:model="showForm" title="{{ $ruleId ? 'Ubah aturan' : 'Aturan baru' }}" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
        <x-mary-form wire:submit="save">
            <div class="grid gap-3">
                <x-mary-input label="Nama aturan" wire:model="name" />
                <x-mary-select label="Jenis" wire:model.live="type" :options="collect(\VentureDrake\LaravelCrm\Models\AutomationRule::TYPES)->map(fn ($t, $k) => ['id' => $k, 'name' => $t['label']])->values()->all()" />
                <div class="text-xs opacity-60">{{ \VentureDrake\LaravelCrm\Models\AutomationRule::TYPES[$type]['hint'] ?? '' }}</div>

                @if($type === 'lead_round_robin')
                    <div>
                        <div class="text-sm font-semibold mb-2">Anggota yang menerima lead (bergiliran)</div>
                        <div class="grid gap-2">
                            @foreach($users as $u)
                                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="checkbox checkbox-sm" value="{{ $u->id }}" wire:model="user_ids"> {{ $u->name }}</label>
                            @endforeach
                        </div>
                        @error('user_ids') <div class="text-error text-xs mt-1">{{ $message }}</div> @enderror
                    </div>
                @elseif($type === 'follow_up_task')
                    <x-mary-select label="Berlaku untuk" wire:model="on" :options="[['id'=>'lead','name'=>'Lead baru'],['id'=>'deal','name'=>'Deal baru']]" />
                    <x-mary-input label="Jatuh tempo (hari setelah dibuat)" type="number" min="0" wire:model="days" />
                    <x-mary-input label="Judul tugas" wire:model="title" hint="{name} diganti judul lead/deal" />
                @elseif($type === 'stale_lead')
                    <x-mary-input label="Dianggap tidak tersentuh setelah (hari)" type="number" min="1" wire:model="days" />
                    <x-mary-input label="Ulangi pengingat tiap (hari)" type="number" min="1" wire:model="repeat_days" />
                @elseif($type === 'overdue_invoice')
                    <x-mary-input label="Ulangi pengingat tiap (hari)" type="number" min="1" wire:model="repeat_days" />
                @endif

                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="toggle toggle-sm" wire:model="is_active"> Aktif</label>
            </div>
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showForm = false" />
                <x-mary-button label="Simpan" class="btn-primary text-white" type="submit" spinner="save" />
            </x-slot:actions>
        </x-mary-form>
    </x-mary-drawer>
</div>
