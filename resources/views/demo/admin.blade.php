<x-crm::app-layout title="Daftar Demo">
<div class="crm-content">
    <x-mary-header title="Daftar Demo" subtitle="Semua yang pernah mendaftar akun percobaan" />
    @if(session('ok'))<div class="alert alert-success mb-3">{{ session('ok') }}</div>@endif
    @if(config('laravel-crm.demo.enabled'))
        <div class="alert mb-4">Link pendaftaran: <a class="link" href="{{ url(route('laravel-crm.demo.register')) }}" target="_blank">{{ url(route('laravel-crm.demo.register')) }}</a></div>
    @else
        <div class="alert alert-warning mb-4">Pendaftaran demo belum aktif. Isi LARAVEL_CRM_DEMO=true di .env.</div>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:.75rem;margin-bottom:1rem">
        @foreach($stats as $label => $value)
            <div class="card bg-base-100 p-4"><div class="text-2xl font-bold">{{ $value }}</div><div class="text-xs opacity-70">{{ $label }}</div></div>
        @endforeach
    </div>

    @if($pending->isNotEmpty())
        <div class="font-semibold mb-2">Menunggu verifikasi email</div>
        <div class="card bg-base-100 overflow-x-auto mb-4">
            <table class="table table-sm">
                <thead><tr><th>Tanggal</th><th>Perusahaan</th><th>Kontak</th><th></th></tr></thead>
                <tbody>
                @foreach($pending as $p)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($p->created_at)->format('d/m/Y H:i') }}</td>
                        <td><div class="font-semibold">{{ $p->company }}</div><div class="text-xs opacity-60">{{ $p->industry }} · {{ $p->company_size }}</div></td>
                        <td><div>{{ $p->name }}</div><div class="text-xs">{{ $p->email }}</div><div class="text-xs">{{ $p->phone }}</div></td>
                        <td>
                            <div style="display:flex;gap:.25rem;justify-content:flex-end">
                                <form method="POST" action="{{ url(route('laravel-crm.demo-list.approve', $p->id)) }}" onsubmit="return confirm('Aktifkan akun ini tanpa verifikasi email?')">@csrf<button class="btn btn-xs btn-success">Setujui</button></form>
                                <form method="POST" action="{{ url(route('laravel-crm.demo-list.reject', $p->id)) }}" onsubmit="return confirm('Tolak pendaftaran ini?')">@csrf<button class="btn btn-xs btn-error">Tolak</button></form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="font-semibold mb-2">Pendaftar akun demo</div>
    <form method="GET" class="mb-3"><input type="search" name="q" value="{{ $q }}" class="input input-sm" placeholder="Cari nama, email, perusahaan..."></form>

    <div class="card bg-base-100 overflow-x-auto">
        <table class="table table-sm">
            <thead><tr><th>Tanggal</th><th>Perusahaan</th><th>Kontak</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php($expired = $r->is_demo && $r->expires_at && \Illuminate\Support\Carbon::parse($r->expires_at)->endOfDay()->isPast())
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i') }}</td>
                    <td><div class="font-semibold">{{ $r->company }}</div><div class="text-xs opacity-60">{{ $r->industry }} · {{ $r->company_size }}</div><div class="text-xs opacity-60">{{ $r->address }}</div></td>
                    <td><div>{{ $r->name }}</div><div class="text-xs">{{ $r->email }}</div><div class="text-xs">{{ $r->phone }}</div></td>
                    <td>
                        @if(! $r->tid) <span class="badge">Dihapus</span>
                        @elseif(! $r->is_demo) <span class="badge badge-info">Customer</span>
                        @elseif($expired) <span class="badge badge-warning">Berakhir</span>
                        @else <span class="badge badge-success">Aktif s/d {{ \Illuminate\Support\Carbon::parse($r->expires_at)->format('d/m') }}</span>
                        @endif
                    </td>
                    <td>
                        @if($r->tid)
                            <div style="display:flex;gap:.25rem;flex-wrap:wrap;justify-content:flex-end">
                                @if($r->is_demo)
                                    <form method="POST" action="{{ url(route('laravel-crm.demo-list.extend', $r->tid)) }}">@csrf<button class="btn btn-xs">+7 hari</button></form>
                                    <form method="POST" action="{{ url(route('laravel-crm.demo-list.convert', $r->tid)) }}" onsubmit="return confirm('Jadikan customer penuh?')">@csrf<button class="btn btn-xs">Jadikan customer</button></form>
                                @endif
                                <a class="btn btn-xs" href="{{ url(route('laravel-crm.tenant-data.show', $r->tid)) }}">Data</a>
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center opacity-60">Belum ada pendaftar.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
</div>
</x-crm::app-layout>
