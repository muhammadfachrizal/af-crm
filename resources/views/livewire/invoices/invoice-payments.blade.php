<div class="mt-4">
    <x-mary-card title="Riwayat pembayaran" shadow separator>
        <x-slot:menu>
            @if($canEdit && $outstanding > 0)
                <x-mary-button label="Catat pembayaran" icon="o-plus" class="btn-sm btn-primary text-white" wire:click="openForm" />
            @endif
        </x-slot:menu>

        <div class="grid grid-cols-3 gap-3 mb-4 text-sm">
            <div><div class="opacity-60 text-xs uppercase">Total</div><div class="font-semibold">{{ number_format($total, 2, ',', '.') }}</div></div>
            <div><div class="opacity-60 text-xs uppercase">Terbayar</div><div class="font-semibold text-success">{{ number_format($paid, 2, ',', '.') }}</div></div>
            <div><div class="opacity-60 text-xs uppercase">Sisa</div><div class="font-semibold {{ $outstanding > 0 ? 'text-warning' : '' }}">{{ number_format($outstanding, 2, ',', '.') }}</div></div>
        </div>

        @if($payments->isEmpty())
            <div class="text-sm opacity-60">Belum ada pembayaran.</div>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr><th>Tanggal</th><th>Metode</th><th>Referensi</th><th>Dicatat oleh</th><th>Nominal</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $p)
                            <tr>
                                <td>{{ $p->paid_at?->format('d M Y') }}</td>
                                <td>{{ $p->method_label }}</td>
                                <td>{{ $p->reference ?: ($p->notes ?: '-') }}</td>
                                <td>{{ $p->user?->name ?? '-' }}</td>
                                <td class="font-medium">{{ number_format($p->amount_value, 2, ',', '.') }}</td>
                                <td>
                                    @if($canEdit && ! $p->is_opening)
                                        <x-mary-button icon="o-x-mark" class="btn-ghost btn-xs" tooltip="Batalkan pembayaran" wire:click="void({{ $p->id }})" wire:confirm="Batalkan pembayaran ini? Sisa tagihan akan dihitung ulang." />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-mary-card>

    <x-mary-drawer wire:model="showForm" title="Catat pembayaran" subtitle="Sisa tagihan {{ number_format($outstanding, 2, ',', '.') }}" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
        <x-mary-form wire:submit="save">
            <div class="grid gap-3">
                <x-mary-input label="Nominal" wire:model="amount" type="number" step="0.01" min="0.01" hint="Boleh sebagian (dicicil)." />
                <x-mary-select label="Metode" wire:model="method" :options="$methods" />
                <x-mary-input label="Tanggal bayar" wire:model="paid_at" type="date" />
                <x-mary-input label="Referensi (opsional)" wire:model="reference" placeholder="No. transfer / bukti" />
                <x-mary-textarea label="Catatan (opsional)" wire:model="notes" rows="2" />
            </div>
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showForm = false" />
                <x-mary-button label="Simpan" class="btn-primary text-white" type="submit" spinner="save" />
            </x-slot:actions>
        </x-mary-form>
    </x-mary-drawer>
</div>
