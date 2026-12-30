<x-crm::app-layout title="Kelola Data">
<div class="crm-content" style="max-width:48rem">
    <x-mary-header title="Kelola data: {{ $tenant->name }}" subtitle="Kode: {{ $tenant->code }}" />
    @if(session('ok'))<div class="alert alert-success mb-3">{{ session('ok') }}</div>@endif
    @if($errors->any())<div class="alert alert-error mb-3">{{ $errors->first() }}</div>@endif
    @php($action = url(route('laravel-crm.tenant-data.action', $tenant->id)))

    <div class="card bg-base-100 p-4 mb-4">
        <div class="font-semibold">Data contoh</div>
        <p class="text-sm opacity-70 mb-3">Produk, organisasi, kontak, lead, deal, dan tugas contoh. Menghapus hanya membuang baris contoh.</p>
        <form method="POST" action="{{ $action }}" onsubmit="return confirm('Lanjutkan?')">
            @csrf
            <button class="btn btn-sm" name="action" value="{{ $hasSample ? 'sample_delete' : 'sample_create' }}">{{ $hasSample ? 'Hapus data contoh' : 'Buat data contoh' }}</button>
        </form>
    </div>

    @foreach([
        ['business', 'Hapus data transaksi', 'Lead, deal, order, invoice, kontak, produk, aktivitas, chat, absensi. User dan master tetap ada.'],
        ['master', 'Hapus transaksi + data master', 'Termasuk pipeline, label, pajak, dan data default lain. User dan pengaturan umum tetap ada.'],
        ['total', 'Hapus tenant beserta seluruh datanya', 'Termasuk semua user. Tidak bisa dikembalikan.'],
    ] as [$value, $title, $text])
        <div class="card bg-base-100 p-4 mb-4 border border-error/40">
            <div class="font-semibold text-error">{{ $title }}</div>
            <p class="text-sm opacity-70 mb-3">{{ $text }}</p>
            <form method="POST" action="{{ $action }}" style="display:flex;gap:.5rem;flex-wrap:wrap" onsubmit="return confirm('Data dihapus permanen. Sudah backup?')">
                @csrf
                <input type="text" name="confirm" class="input input-sm" placeholder="Ketik {{ $tenant->code }}" autocomplete="off" required>
                <button class="btn btn-sm btn-error" name="action" value="{{ $value }}">{{ $title }}</button>
            </form>
        </div>
    @endforeach
</div>
</x-crm::app-layout>
