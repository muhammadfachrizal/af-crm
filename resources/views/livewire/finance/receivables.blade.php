<div class="crm-content">
    <x-mary-header title="Piutang" subtitle="Invoice yang belum dibayar, dikelompokkan menurut umur tunggakan" separator progress-indicator>
        <x-slot:actions>
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" class="toggle toggle-sm" wire:model.live="mine"> Hanya milik saya
            </label>
        </x-slot:actions>
    </x-mary-header>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
        <x-mary-card shadow class="!p-4"><div class="text-xs uppercase opacity-60">Total piutang</div><div class="text-xl font-bold">{{ number_format($report['summary']['total_outstanding'], 0, ',', '.') }}</div><div class="text-xs opacity-60">{{ $report['summary']['invoice_count'] }} invoice</div></x-mary-card>
        <x-mary-card shadow class="!p-4"><div class="text-xs uppercase opacity-60">Lewat jatuh tempo</div><div class="text-xl font-bold text-error">{{ number_format($report['summary']['total_overdue'], 0, ',', '.') }}</div><div class="text-xs opacity-60">{{ $report['summary']['overdue_count'] }} invoice</div></x-mary-card>
        @foreach(['d1_30', 'd31_60'] as $k)
            <x-mary-card shadow class="!p-4 cursor-pointer {{ $bucket === $k ? 'ring-2 ring-primary' : '' }}" wire:click="setBucket('{{ $k }}')">
                <div class="text-xs uppercase opacity-60">{{ $report['buckets'][$k]['label'] }}</div>
                <div class="text-xl font-bold">{{ number_format($report['buckets'][$k]['amount'], 0, ',', '.') }}</div>
                <div class="text-xs opacity-60">{{ $report['buckets'][$k]['count'] }} invoice</div>
            </x-mary-card>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($report['buckets'] as $k => $b)
            <button type="button" wire:click="setBucket('{{ $k }}')" class="btn btn-sm {{ $bucket === $k ? 'btn-primary text-white' : 'btn-ghost border border-base-300' }}">
                {{ $b['label'] }} <span class="badge badge-sm">{{ $b['count'] }}</span>
            </button>
        @endforeach
    </div>

    <x-mary-card shadow>
        @if($invoices->isEmpty())
            <div class="text-sm opacity-60">Tidak ada piutang pada kelompok ini.</div>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Invoice</th><th>Pelanggan</th><th>Jatuh tempo</th><th>Terlambat</th><th>Total</th><th>Sisa</th></tr></thead>
                    <tbody>
                        @foreach($invoices as $r)
                            <tr>
                                <td><a class="link link-hover font-medium" href="{{ url(route('laravel-crm.invoices.show', $r['pk'])) }}">{{ $r['invoice_id'] }}</a></td>
                                <td>{{ $r['customer'] }}</td>
                                <td>{{ $r['due_date'] ?? '-' }}</td>
                                <td>@if($r['days_overdue'] > 0)<span class="badge badge-error badge-sm text-white">{{ $r['days_overdue'] }} hari</span>@else - @endif</td>
                                <td>{{ number_format($r['total'], 0, ',', '.') }}</td>
                                <td class="font-semibold">{{ number_format($r['outstanding'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-mary-card>

    @if(count($report['customers']))
        <x-mary-card title="Pelanggan dengan piutang terbesar" shadow class="mt-4">
            <div class="grid gap-2">
                @foreach($report['customers'] as $c)
                    <div class="flex justify-between gap-3 text-sm"><span class="truncate">{{ $c['name'] }} <span class="opacity-60">({{ $c['invoices'] }})</span></span><span class="font-medium">{{ number_format($c['amount'], 0, ',', '.') }}</span></div>
                @endforeach
            </div>
        </x-mary-card>
    @endif
</div>
