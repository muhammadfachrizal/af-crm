<div class="crm-content">
    <x-mary-header title="Audit Log" subtitle="Siapa mengubah apa, kapan" separator progress-indicator />

    <x-mary-card shadow class="mb-4">
        <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <x-mary-select label="Jenis data" wire:model.live="type" :options="$types" placeholder="Semua" />
            <x-mary-select label="Aksi" wire:model.live="event" :options="[['id'=>'created','name'=>'Dibuat'],['id'=>'updated','name'=>'Diubah'],['id'=>'deleted','name'=>'Dihapus'],['id'=>'restored','name'=>'Dipulihkan']]" placeholder="Semua" />
            <x-mary-select label="User" wire:model.live="user_id" :options="$users" option-label="name" option-value="id" placeholder="Semua" />
            <x-mary-input label="Dari" type="date" wire:model.live="from" />
            <x-mary-input label="Sampai" type="date" wire:model.live="to" />
        </div>
    </x-mary-card>

    <x-mary-card shadow>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Waktu</th><th>User</th><th>Aksi</th><th>Data</th><th>Perubahan</th></tr></thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                            <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td><span class="badge badge-sm {{ $log->event === 'deleted' ? 'badge-error text-white' : 'badge-ghost' }}">{{ $log->event }}</span></td>
                            <td>{{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}</td>
                            <td class="text-xs">
                                @foreach(($log->changes ?? []) as $field => $pair)
                                    <div><span class="font-medium">{{ \Illuminate\Support\Str::headline($field) }}</span>:
                                        <span class="line-through opacity-60">{{ is_scalar($pair[0] ?? null) ? $pair[0] : '' }}</span> &rarr; {{ is_scalar($pair[1] ?? null) ? $pair[1] : '' }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="opacity-60">Belum ada catatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $logs->links() }}</div>
    </x-mary-card>
</div>
