<x-crm::app-layout title="Pengajuan Demo">
<div class="crm-content">
    <x-mary-header title="Pengajuan Demo" subtitle="Permintaan presentasi dari calon customer" />
    @if(session('ok'))<div class="alert alert-success mb-3">{{ session('ok') }}</div>@endif
    <div class="alert mb-3">Link form: <a class="link" href="{{ url(route('laravel-crm.demo.request')) }}" target="_blank">{{ url(route('laravel-crm.demo.request')) }}</a></div>
    @php($labels = ['new' => 'Baru', 'contacted' => 'Sudah dihubungi', 'done' => 'Selesai'])

    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem">
        <a class="btn btn-sm {{ $status ? '' : 'btn-primary text-white' }}" href="{{ url(route('laravel-crm.demo-requests.index')) }}">Semua ({{ $counts->sum() }})</a>
        @foreach($labels as $value => $label)
            <a class="btn btn-sm {{ $status === $value ? 'btn-primary text-white' : '' }}" href="{{ url(route('laravel-crm.demo-requests.index', ['status' => $value])) }}">{{ $label }} ({{ $counts[$value] ?? 0 }})</a>
        @endforeach
    </div>

    <div class="card bg-base-100 overflow-x-auto">
        <table class="table table-sm">
            <thead><tr><th>Tanggal</th><th>Perusahaan</th><th>Kontak</th><th>Jadwal / kebutuhan</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($rows as $d)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($d->created_at)->format('d/m/Y H:i') }}</td>
                    <td><div class="font-semibold">{{ $d->company }}</div><div class="text-xs opacity-60">{{ $d->industry }} · {{ $d->company_size }}</div><div class="text-xs opacity-60">{{ $d->address }}</div></td>
                    <td><div>{{ $d->name }}</div><div class="text-xs">{{ $d->email }}</div><div class="text-xs">{{ $d->phone }}</div></td>
                    <td><div>{{ $d->preferred_date ? \Illuminate\Support\Carbon::parse($d->preferred_date)->format('d/m/Y') : '-' }}</div><div class="text-xs opacity-70" style="max-width:20rem">{{ $d->message }}</div></td>
                    <td>
                        <form method="POST" action="{{ url(route('laravel-crm.demo-list.request-status', $d->id)) }}">
                            @csrf
                            <select name="status" class="select select-xs" onchange="this.form.submit()">
                                @foreach($labels as $value => $label)
                                    <option value="{{ $value }}" @selected($d->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center opacity-60">Belum ada pengajuan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
</div>
</x-crm::app-layout>
