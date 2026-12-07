<div class="crm-content">
    <x-mary-header title="Persetujuan" subtitle="Diskon di atas batas harus disetujui sebelum dokumen dikirim" separator progress-indicator />

    <div class="flex flex-wrap gap-2 mb-4">
        @foreach(['pending' => 'Menunggu saya', 'mine' => 'Yang saya ajukan', 'all' => 'Semua'] as $k => $label)
            <button type="button" wire:click="setTab('{{ $k }}')" class="btn btn-sm {{ $tab === $k ? 'btn-primary text-white' : 'btn-ghost border border-base-300' }}">{{ $label }}</button>
        @endforeach
    </div>

    <x-mary-card shadow>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Dokumen</th><th>Tindakan</th><th>Diskon</th><th>Diajukan oleh</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($items as $a)
                        @php($doc = $a->approvable)
                        <tr>
                            <td class="font-medium">{{ $doc ? strtoupper((string) $service->typeOf($doc)).' '.($doc->quote_id ?? $doc->order_id ?? $doc->invoice_id) : '-' }}</td>
                            <td>{{ \VentureDrake\LaravelCrm\Models\Approval::ACTIONS[$a->action] ?? $a->action }}</td>
                            <td>{{ $a->discount_percent }}% <span class="opacity-60 text-xs">(batas {{ $a->rule?->threshold_percent }}%)</span></td>
                            <td>{{ $a->requester?->name ?? '-' }}<div class="text-xs opacity-60">{{ $a->created_at?->format('d M H:i') }}</div></td>
                            <td>
                                <span class="badge badge-sm {{ ['pending' => 'badge-warning', 'approved' => 'badge-success text-white', 'rejected' => 'badge-error text-white', 'superseded' => 'badge-ghost'][$a->status] ?? 'badge-ghost' }}">{{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'superseded' => 'Kedaluwarsa'][$a->status] ?? $a->status }}</span>
                                @if($a->decider)<div class="text-xs opacity-60">{{ $a->decider->name }}</div>@endif
                                @if($a->decision_note)<div class="text-xs opacity-60">{{ $a->decision_note }}</div>@endif
                            </td>
                            <td>
                                @if($service->canDecide($a, auth()->user()))
                                    <x-mary-button label="Putuskan" icon="o-check" class="btn-sm btn-primary text-white" wire:click="openDecision({{ $a->id }})" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="opacity-60">Tidak ada permintaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-mary-card>

    @if($canManage)
        <x-mary-card title="Aturan persetujuan" subtitle="Batas diskon yang butuh persetujuan" shadow class="mt-6">
            <x-slot:menu><x-mary-button label="Tambah aturan" icon="o-plus" class="btn-sm btn-primary text-white" wire:click="createRule" /></x-slot:menu>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Nama</th><th>Dokumen</th><th>Batas</th><th>Approver</th><th>Aktif</th><th></th></tr></thead>
                    <tbody>
                        @forelse($rules as $r)
                            <tr>
                                <td class="font-medium">{{ $r->name }}</td>
                                <td>{{ collect($r->document_types)->map(fn ($t) => $docTypes[$t] ?? $t)->implode(', ') }}</td>
                                <td>&gt; {{ $r->threshold_percent }}%</td>
                                <td>{{ $r->approver_user_id ? ($r->approverUser?->name ?? 'User') : ($r->approver_role ? 'Role: '.$r->approver_role : 'Pengelola pengaturan') }}</td>
                                <td>{{ $r->is_active ? 'Ya' : 'Tidak' }}</td>
                                <td>
                                    <div class="flex flex-wrap gap-1 justify-end">
                                        <x-mary-button icon="o-pencil" class="btn-ghost btn-sm" wire:click="editRule({{ $r->id }})" />
                                        <x-mary-button icon="o-trash" class="btn-ghost btn-sm" wire:click="deleteRule({{ $r->id }})" wire:confirm="Hapus aturan ini?" />
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="opacity-60">Belum ada aturan: semua diskon diizinkan tanpa persetujuan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="text-xs opacity-60 mt-3">Persetujuan hanya berlaku untuk angka diskon yang disetujui. Kalau diskon diubah lagi, diminta ulang. Penjualan kasir (Quick Sale) tidak melewati persetujuan.</div>
        </x-mary-card>
    @endif

    <x-mary-drawer wire:model="showDecision" title="Putuskan permintaan" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
        <x-mary-textarea label="Catatan (opsional)" wire:model="decisionNote" rows="3" />
        <x-slot:actions>
            <x-mary-button label="Tolak" class="btn-error text-white" wire:click="decide(false)" spinner="decide" />
            <x-mary-button label="Setujui" class="btn-success text-white" wire:click="decide(true)" spinner="decide" />
        </x-slot:actions>
    </x-mary-drawer>

    <x-mary-drawer wire:model="showRule" title="{{ $ruleId ? 'Ubah aturan' : 'Aturan baru' }}" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
        <x-mary-form wire:submit="saveRule">
            <div class="grid gap-3">
                <x-mary-input label="Nama aturan" wire:model="ruleName" placeholder="mis. Diskon besar" />
                <div>
                    <div class="text-sm font-semibold mb-2">Berlaku untuk dokumen</div>
                    <div class="flex flex-wrap gap-4">
                        @foreach($docTypes as $k => $label)
                            <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="checkbox checkbox-sm" value="{{ $k }}" wire:model="ruleTypes"> {{ $label }}</label>
                        @endforeach
                    </div>
                    @error('ruleTypes') <div class="text-error text-xs mt-1">{{ $message }}</div> @enderror
                </div>
                <x-mary-input label="Butuh persetujuan jika diskon lebih dari (%)" type="number" step="0.01" min="0.01" max="100" wire:model="ruleThreshold" />
                <x-mary-select label="Siapa yang menyetujui" wire:model.live="approverMode" :options="[['id'=>'permission','name'=>'Pengelola pengaturan (izin edit settings)'],['id'=>'role','name'=>'Semua user dengan role tertentu'],['id'=>'user','name'=>'Satu user tertentu']]" />
                @if($approverMode === 'role')
                    <x-mary-select label="Role" wire:model="approverRole" :options="collect($roles)->map(fn ($r) => ['id' => $r, 'name' => $r])->all()" placeholder="Pilih role" />
                @elseif($approverMode === 'user')
                    <x-mary-select label="User" wire:model="approverUserId" :options="$users" option-label="name" option-value="id" placeholder="Pilih user" />
                @endif
                <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="toggle toggle-sm" wire:model="ruleActive"> Aktif</label>
            </div>
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showRule = false" />
                <x-mary-button label="Simpan" class="btn-primary text-white" type="submit" spinner="saveRule" />
            </x-slot:actions>
        </x-mary-form>
    </x-mary-drawer>
</div>
