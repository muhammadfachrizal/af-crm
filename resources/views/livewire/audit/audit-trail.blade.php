<div class="mt-4">
    <x-mary-card title="Riwayat perubahan" subtitle="{{ $total }} catatan" shadow separator>
        @forelse($logs as $log)
            <div class="py-2 border-b border-base-200 last:border-0 text-sm">
                <div class="flex flex-wrap justify-between gap-2">
                    <span class="font-medium">{{ $log->user?->name ?? 'Sistem' }}
                        <span class="opacity-60 font-normal">
                            @switch($log->event)
                                @case('created') membuat data @break
                                @case('updated') mengubah data @break
                                @case('deleted') menghapus data @break
                                @case('restored') memulihkan data @break
                            @endswitch
                        </span>
                    </span>
                    <span class="text-xs opacity-60">{{ $log->created_at?->format('d M Y H:i') }}</span>
                </div>
                @if($log->event === 'updated' && $log->changes)
                    <ul class="mt-1 text-xs opacity-80 grid gap-0.5">
                        @foreach($log->changes as $field => $pair)
                            <li><span class="font-medium">{{ \Illuminate\Support\Str::headline($field) }}</span>:
                                <span class="line-through opacity-60">{{ is_scalar($pair[0] ?? null) ? ($pair[0] === '' ? '(kosong)' : $pair[0]) : '(kosong)' }}</span>
                                &rarr; {{ is_scalar($pair[1] ?? null) ? ($pair[1] === '' ? '(kosong)' : $pair[1]) : '(kosong)' }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <div class="text-sm opacity-60">Belum ada riwayat.</div>
        @endforelse

        @if($total > $logs->count())
            <div class="mt-3"><x-mary-button label="Tampilkan lebih banyak" class="btn-sm btn-ghost" wire:click="more" /></div>
        @endif
    </x-mary-card>
</div>
