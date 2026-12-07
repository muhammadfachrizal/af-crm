@php
    $money = fn ($cents) => number_format($cents / 100, 0, ',', '.');
    $tabs = ['mine' => 'Komisi saya', 'ranking' => 'Peringkat'];
    if ($manage) { $tabs += ['entries' => 'Buku komisi', 'payouts' => 'Payout', 'plans' => 'Skema', 'targets' => 'Target']; }
@endphp
<div class="crm-content">
    <x-mary-header title="Komisi & Performa" subtitle="Target, pencapaian, komisi, dan pembayarannya" separator progress-indicator>
        <x-slot:actions>
            <input type="month" class="input input-sm" wire:model.live="period">
        </x-slot:actions>
    </x-mary-header>

    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($tabs as $k => $label)
            <button type="button" wire:click="setTab('{{ $k }}')" class="btn btn-sm {{ $tab === $k ? 'btn-primary text-white' : 'btn-ghost border border-base-300' }}">{{ $label }}</button>
        @endforeach
    </div>

    {{-- ===================== KOMISI SAYA ===================== --}}
    @if($tab === 'mine')
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
            <x-mary-card shadow class="!p-4"><div class="text-xs uppercase opacity-60">Penjualan terbayar</div><div class="text-xl font-bold">{{ number_format($summary['achieved'], 0, ',', '.') }}</div>
                <div class="text-xs opacity-60">Target {{ $summary['target'] > 0 ? number_format($summary['target'], 0, ',', '.') : '-' }}@if($summary['percent'] !== null) &middot; {{ $summary['percent'] }}%@endif</div></x-mary-card>
            <x-mary-card shadow class="!p-4"><div class="text-xs uppercase opacity-60">Komisi bulan ini</div><div class="text-xl font-bold">{{ number_format($summary['commission_period'], 0, ',', '.') }}</div></x-mary-card>
            <x-mary-card shadow class="!p-4"><div class="text-xs uppercase opacity-60">Belum dibayar</div><div class="text-xl font-bold text-warning">{{ number_format($summary['commission_open'], 0, ',', '.') }}</div></x-mary-card>
            <x-mary-card shadow class="!p-4"><div class="text-xs uppercase opacity-60">Sudah dibayar (total)</div><div class="text-xl font-bold text-success">{{ number_format($summary['commission_paid_total'], 0, ',', '.') }}</div></x-mary-card>
        </div>
        @if($summary['plan'])
            <div class="text-xs opacity-70 mb-3">Skema: <b>{{ $summary['plan']['name'] }}</b> ({{ $summary['plan']['calc'] === 'tiered' ? 'bertingkat' : $summary['plan']['rate'].'%' }}, {{ $summary['plan']['basis'] === 'payment' ? 'per pembayaran masuk' : 'saat invoice lunas' }})</div>
        @else
            <div class="text-xs opacity-70 mb-3">Kamu belum punya skema komisi.</div>
        @endif

        <x-mary-card title="Rincian komisi {{ $period }}" shadow>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Dasar</th><th>Persen</th><th>Komisi</th><th>Payout</th></tr></thead>
                <tbody>
                    @forelse($myEntries as $e)
                        <tr>
                            <td>{{ $e->created_at?->format('d M') }}</td>
                            <td>{{ $e->note }} @if($e->type === 'reversal')<span class="badge badge-error badge-sm text-white">pembalikan</span>@endif</td>
                            <td>{{ $money($e->base_amount) }}</td><td>{{ $e->rate }}%</td>
                            <td class="font-semibold {{ $e->amount < 0 ? 'text-error' : '' }}">{{ $money($e->amount) }}</td>
                            <td>{{ $e->commission_payout_id ? 'Ya' : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="opacity-60">Belum ada komisi pada bulan ini.</td></tr>
                    @endforelse
                </tbody></table></div>
        </x-mary-card>

        <x-mary-card title="Payout saya" shadow class="mt-4">
            <div class="grid gap-2 text-sm">
                @forelse($myPayouts as $p)
                    <div class="flex justify-between gap-3"><span>s/d {{ $p->period_to?->format('d M Y') }} <span class="badge badge-sm badge-ghost">{{ ['draft' => 'Draf', 'approved' => 'Disetujui', 'paid' => 'Dibayar'][$p->status] ?? $p->status }}</span></span><span class="font-medium">{{ $money($p->total) }}</span></div>
                @empty
                    <div class="opacity-60">Belum ada payout.</div>
                @endforelse
            </div>
        </x-mary-card>
    @endif

    {{-- ===================== PERINGKAT ===================== --}}
    @if($tab === 'ranking')
        <x-mary-card shadow>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>#</th><th>Agen</th><th>Penjualan terbayar</th><th>Target</th><th>Capaian</th>@if($manage)<th>Komisi</th>@endif</tr></thead>
                <tbody>
                    @forelse($rows as $r)
                        <tr class="{{ $r['user_id'] === auth()->id() ? 'bg-base-200' : '' }}">
                            <td class="font-bold">{{ $r['rank'] }}</td><td>{{ $r['name'] }}</td>
                            <td>{{ number_format($r['achieved'], 0, ',', '.') }}</td>
                            <td>{{ $r['target'] > 0 ? number_format($r['target'], 0, ',', '.') : '-' }}</td>
                            <td style="min-width:9rem">@if($r['percent'] !== null)<progress class="progress progress-success w-24" value="{{ min($r['percent'], 100) }}" max="100"></progress> {{ $r['percent'] }}%@else - @endif</td>
                            @if($manage)<td>{{ number_format($r['commission'], 0, ',', '.') }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="6" class="opacity-60">Belum ada data pada bulan ini.</td></tr>
                    @endforelse
                </tbody></table></div>
            <div class="text-xs opacity-60 mt-3">Penjualan terbayar = pembayaran yang masuk dari invoice milik agen, tanpa pajak.</div>
        </x-mary-card>
    @endif

    {{-- ===================== BUKU KOMISI ===================== --}}
    @if($manage && $tab === 'entries')
        <x-mary-card shadow>
            <div class="mb-3 max-w-xs"><x-mary-select label="Agen" wire:model.live="filterUser" :options="$users" option-label="name" option-value="id" placeholder="Semua" /></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Tanggal</th><th>Agen</th><th>Keterangan</th><th>Dasar</th><th>%</th><th>Komisi</th><th>Payout</th></tr></thead>
                <tbody>
                    @forelse($entries as $e)
                        <tr>
                            <td>{{ $e->created_at?->format('d M H:i') }}</td><td>{{ $e->user?->name }}</td>
                            <td>{{ $e->note }} @if($e->type === 'reversal')<span class="badge badge-error badge-sm text-white">pembalikan</span>@endif</td>
                            <td>{{ $money($e->base_amount) }}</td><td>{{ $e->rate }}</td>
                            <td class="font-semibold {{ $e->amount < 0 ? 'text-error' : '' }}">{{ $money($e->amount) }}</td><td>{{ $e->commission_payout_id ? '#'.$e->commission_payout_id : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="opacity-60">Belum ada komisi pada bulan ini.</td></tr>
                    @endforelse
                </tbody></table></div>
        </x-mary-card>
    @endif

    {{-- ===================== PAYOUT ===================== --}}
    @if($manage && $tab === 'payouts')
        <x-mary-card shadow class="mb-4">
            <div class="flex flex-wrap items-end gap-3">
                <div><div class="text-xs uppercase opacity-60">Komisi belum masuk payout</div><div class="text-xl font-bold">{{ $money($openTotal) }}</div></div>
                <x-mary-input label="Sampai tanggal" type="date" wire:model="payTo" />
                <x-mary-button label="Buat draf payout" icon="o-banknotes" class="btn-primary text-white" wire:click="generate" wire:confirm="Buat draf payout untuk semua agen yang saldonya positif?" spinner="generate" />
            </div>
            <div class="text-xs opacity-60 mt-2">Agen yang saldonya belum positif (mis. terpotong pembalikan) dilewati dan saldonya terbawa ke payout berikutnya.</div>
        </x-mary-card>
        <x-mary-card shadow>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>#</th><th>Agen</th><th>Periode s/d</th><th>Total</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($payouts as $p)
                        <tr>
                            <td>{{ $p->id }}</td><td>{{ $p->user?->name }}</td><td>{{ $p->period_to?->format('d M Y') }}</td><td class="font-semibold">{{ $money($p->total) }}</td>
                            <td><span class="badge badge-sm {{ ['draft' => 'badge-ghost', 'approved' => 'badge-warning', 'paid' => 'badge-success text-white'][$p->status] ?? '' }}">{{ ['draft' => 'Draf', 'approved' => 'Disetujui', 'paid' => 'Dibayar'][$p->status] ?? $p->status }}</span>@if($p->paid_reference)<div class="text-xs opacity-60">{{ $p->paid_reference }}</div>@endif</td>
                            <td><div class="flex flex-wrap gap-1 justify-end">
                                @if($p->status === 'draft')
                                    <x-mary-button label="Setujui" class="btn-xs btn-primary text-white" wire:click="approve({{ $p->id }})" />
                                    <x-mary-button icon="o-trash" class="btn-xs btn-ghost" wire:click="deleteDraft({{ $p->id }})" wire:confirm="Hapus draf ini? Komisinya kembali jadi belum masuk payout." />
                                @elseif($p->status === 'approved')
                                    <x-mary-button label="Tandai dibayar" class="btn-xs btn-success text-white" wire:click="openPay({{ $p->id }})" />
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="opacity-60">Belum ada payout.</td></tr>
                    @endforelse
                </tbody></table></div>
        </x-mary-card>
        <x-mary-drawer wire:model="showPay" title="Tandai sudah dibayar" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
            <x-mary-input label="Referensi pembayaran (opsional)" wire:model="payReference" placeholder="No. transfer / bukti" />
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showPay = false" />
                <x-mary-button label="Simpan" class="btn-success text-white" wire:click="markPaid" spinner="markPaid" />
            </x-slot:actions>
        </x-mary-drawer>
    @endif

    {{-- ===================== SKEMA ===================== --}}
    @if($manage && $tab === 'plans')
        <x-mary-card shadow>
            <div class="flex justify-end mb-4">
            <x-mary-button
                label="Tambah skema"
                icon="o-plus"
                class="btn-sm btn-primary text-white"
                wire:click="createPlan"
            />
        </div>
        <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Nama</th><th>Hitungan</th><th>Basis</th><th>Agen</th><th>Aktif</th><th></th></tr></thead>
                <tbody>
                    @forelse($plans as $p)
                        <tr>
                            <td class="font-medium">{{ $p->name }}</td>
                            <td>{{ $p->calc === 'tiered' ? 'Bertingkat' : $p->rate.'%' }}{{ $p->excl_tax ? ' (tanpa pajak)' : '' }}</td>
                            <td class="text-sm">{{ $p->basis === 'payment' ? 'Per pembayaran masuk' : 'Saat invoice lunas' }}</td>
                            <td>{{ $p->assignments_count }}</td><td>{{ $p->is_active ? 'Ya' : 'Tidak' }}</td>
                            <td><div class="flex flex-wrap gap-1 justify-end">
                                <x-mary-button icon="o-pencil" class="btn-ghost btn-sm" wire:click="editPlan({{ $p->id }})" />
                                <x-mary-button icon="o-trash" class="btn-ghost btn-sm" wire:click="deletePlan({{ $p->id }})" wire:confirm="Hapus skema ini?" />
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="opacity-60">Belum ada skema. Komisi hanya dicatat untuk agen yang punya skema.</td></tr>
                    @endforelse
                </tbody></table></div>
            <div class="text-xs opacity-60 mt-3">Komisi hanya diakui untuk pembayaran / invoice lunas SETELAH tanggal mulai skema; data lama tidak dihitung ulang. Agen = pemilik invoice.</div>
        </x-mary-card>

        <x-mary-drawer wire:model="showPlan" title="{{ $planId ? 'Ubah skema' : 'Skema baru' }}" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
            <x-mary-form wire:submit="savePlan">
                <div class="grid gap-3">
                    <x-mary-input label="Nama skema" wire:model="planName" placeholder="mis. Sales Retail 5%" />
                    <x-mary-select label="Kapan komisi diakui" wire:model="basis" :options="[['id'=>'invoice_paid','name'=>'Saat invoice lunas penuh (disarankan)'],['id'=>'payment','name'=>'Tiap pembayaran masuk (ikut cicilan)']]" />
                    <x-mary-select label="Cara hitung" wire:model.live="calc" :options="[['id'=>'percent','name'=>'Persen tetap'],['id'=>'tiered','name'=>'Bertingkat per bulan']]" />
                    @if($calc === 'percent')
                        <x-mary-input label="Persen komisi" type="number" step="0.001" min="0" max="100" wire:model="rate" suffix="%" />
                    @else
                        <x-mary-textarea label="Tingkat (satu per baris: batas awal|persen)" wire:model="tiersText" rows="4" placeholder="0|2&#10;50000000|3&#10;100000000|4" hint="Tiap persen hanya berlaku untuk porsi penjualan bulanan di atas batas awalnya." />
                        @error('tiersText') <div class="text-error text-xs">{{ $message }}</div> @enderror
                    @endif
                    <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="toggle toggle-sm" wire:model="exclTax"> Dasar komisi tanpa pajak</label>
                    <x-mary-input label="Berlaku mulai" type="date" wire:model="startsAt" />
                    <div>
                        <div class="text-sm font-semibold mb-2">Agen yang memakai skema ini</div>
                        <div class="grid gap-2">@foreach($users as $u)<label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="checkbox checkbox-sm" value="{{ $u->id }}" wire:model="planUsers"> {{ $u->name }}</label>@endforeach</div>
                        <div class="text-xs opacity-60 mt-1">Agen yang dipilih dipindahkan dari skema lamanya (satu skema per agen).</div>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer text-sm"><input type="checkbox" class="toggle toggle-sm" wire:model="planActive"> Aktif</label>
                </div>
                <x-slot:actions>
                    <x-mary-button label="Batal" @click="$wire.showPlan = false" />
                    <x-mary-button label="Simpan" class="btn-primary text-white" type="submit" spinner="savePlan" />
                </x-slot:actions>
            </x-mary-form>
        </x-mary-drawer>
    @endif

    {{-- ===================== TARGET ===================== --}}
    @if($manage && $tab === 'targets')
        <x-mary-card title="Target penjualan {{ $period }}" subtitle="Dalam satuan mata uang. Kosongkan / 0 untuk menghapus." shadow>
            <div class="grid gap-3 max-w-xl">
                @foreach($users as $u)
                    <div class="flex items-center gap-3"><div class="flex-1 text-sm">{{ $u->name }}</div><input type="number" min="0" step="1" class="input input-sm w-44" wire:model="targets.{{ $u->id }}" placeholder="0"></div>
                @endforeach
            </div>
            <x-slot:actions><x-mary-button label="Simpan target" class="btn-primary text-white" wire:click="saveTargets" spinner="saveTargets" /></x-slot:actions>
        </x-mary-card>
    @endif
</div>
