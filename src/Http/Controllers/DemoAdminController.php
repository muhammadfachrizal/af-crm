<?php

namespace VentureDrake\LaravelCrm\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use VentureDrake\LaravelCrm\Models\Tenant;
use VentureDrake\LaravelCrm\Support\CurrentTenant;
use VentureDrake\LaravelCrm\Support\DemoActivator;
use VentureDrake\LaravelCrm\Support\SampleData;
use VentureDrake\LaravelCrm\Support\TenantAuditLog;
use VentureDrake\LaravelCrm\Support\TenantPurger;

/** Khusus Super Admin: daftar pendaftar demo dan kelola data tenant. */
class DemoAdminController
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $base = DB::table('crm_demo_registrations as r')->leftJoin('crm_tenants as t', 't.id', '=', 'r.tenant_id');

        $stats = [
            'Total pernah daftar' => (clone $base)->count(),
            'Daftar bulan ini' => (clone $base)->where('r.created_at', '>=', now()->startOfMonth())->count(),
            'Demo aktif' => (clone $base)->where('t.is_demo', true)->where('t.status', 'active')->whereDate('t.expires_at', '>=', today())->count(),
            'Kedaluwarsa' => (clone $base)->where('t.is_demo', true)->whereDate('t.expires_at', '<', today())->count(),
            'Jadi customer' => (clone $base)->where('t.is_demo', false)->whereNotNull('t.id')->count(),
        ];

        $rows = $base->when($q, fn ($query) => $query->where(fn ($w) => $w->where('r.name', 'like', "%{$q}%")->orWhere('r.email', 'like', "%{$q}%")->orWhere('r.company', 'like', "%{$q}%")))
            ->select('r.*', 't.id as tid', 't.expires_at', 't.is_demo')
            ->orderByDesc('r.id')->paginate(25)->withQueryString();

        $pending = DB::table('crm_demo_pending')->orderByDesc('id')->limit(100)->get()
            ->map(fn ($p) => (object) (json_decode($p->payload, true) + ['id' => $p->id, 'created_at' => $p->created_at]));
        $stats['Menunggu verifikasi'] = DB::table('crm_demo_pending')->count();

        return view('laravel-crm::demo.admin', compact('rows', 'stats', 'q', 'pending'));
    }

    public function requests(Request $request)
    {
        $status = $request->query('status');
        $rows = DB::table('crm_demo_requests')->when($status, fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = DB::table('crm_demo_requests')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('laravel-crm::demo.requests', compact('rows', 'counts', 'status'));
    }

    public function approve(int $id, DemoActivator $activator)
    {
        $pending = DB::table('crm_demo_pending')->where('id', $id)->first();
        abort_unless($pending, 404);
        $data = json_decode($pending->payload, true);

        return Cache::lock('crm:demo:'.$pending->token, 60)->block(10, function () use ($pending, $data, $activator, $id) {
            if (! DB::table('crm_demo_pending')->where('id', $id)->exists()) {
                return back()->with('ok', 'Pendaftaran ini sudah diproses.');
            }

            if (DB::table('users')->where('email', $data['email'])->exists()) {
                DB::table('crm_demo_pending')->where('id', $id)->delete();

                return back()->with('ok', 'Email sudah punya akun; antrean dihapus.');
            }

            $activator->activate($pending, 'Disetujui manual');
            $note = 'Akun aktif. Pendaftar sudah diberi tahu lewat email.';

            try {
                $login = rtrim(config('app.url'), '/').route('laravel-crm.login', [], false);
                Mail::raw("Halo {$data['name']},\n\nAkun demo Anda sudah aktif. Masuk di {$login} dengan email ini dan kata sandi yang Anda buat.", fn ($m) => $m->to($data['email'])->subject('Akun demo Pintrax CRM sudah aktif'));
            } catch (\Throwable $e) {
                report($e);
                $note = 'Akun aktif, tapi email gagal terkirim. Kabari pendaftar di '.$data['phone'].'.';
            }

            return back()->with('ok', $note);
        });
    }

    public function reject(int $id)
    {
        DB::table('crm_demo_pending')->where('id', $id)->delete();

        return back()->with('ok', 'Pendaftaran ditolak.');
    }

    public function requestStatus(Request $request, int $id)
    {
        $status = $request->validate(['status' => 'required|in:new,contacted,done'])['status'];
        DB::table('crm_demo_requests')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);

        return back()->with('ok', 'Status pengajuan diperbarui.');
    }

    public function extend(int $tenant)
    {
        $t = Tenant::findOrFail($tenant);
        $from = $t->expires_at && $t->expires_at->isFuture() ? $t->expires_at : today();
        $t->update(['expires_at' => $from->copy()->addDays(7), 'status' => 'active']);
        TenantAuditLog::record('tenant.demo.extend', $t->id);

        return back()->with('ok', "Demo {$t->name} diperpanjang 7 hari.");
    }

    public function convert(int $tenant)
    {
        $t = Tenant::findOrFail($tenant);
        $t->forceFill(['is_demo' => false, 'expires_at' => null, 'max_users' => null, 'modules' => null, 'status' => 'active'])->save();
        TenantAuditLog::record('tenant.demo.convert', $t->id);

        return back()->with('ok', "{$t->name} sekarang customer penuh.");
    }

    public function data(int $tenant, SampleData $sample)
    {
        $t = Tenant::findOrFail($tenant);

        return view('laravel-crm::demo.data', ['tenant' => $t, 'hasSample' => $sample->exists($t->id)]);
    }

    public function dataAction(Request $request, int $tenant, SampleData $sample, TenantPurger $purger)
    {
        $t = Tenant::findOrFail($tenant);
        $action = $request->validate(['action' => 'required|in:sample_create,sample_delete,business,master,total'])['action'];

        if ($action === 'sample_create') {
            $sample->create($t->id, DB::table('users')->where('tenant_id', $t->id)->orderBy('id')->value('id'));

            return back()->with('ok', 'Data contoh dibuat.');
        }

        if ($action === 'sample_delete') {
            return back()->with('ok', $sample->delete($t->id).' baris data contoh dihapus.');
        }

        // hapus permanen: wajib ketik kode tenant
        $request->validate(['confirm' => 'required|in:'.$t->code], ['confirm.*' => 'Ketik kode tenant persis: '.$t->code]);
        abort_if($action === 'total' && ($t->id === (int) Tenant::orderBy('id')->value('id') || $t->id === (int) auth()->user()->tenant_id), 422, 'Tenant utama tidak boleh dihapus.');

        TenantAuditLog::record('tenant.purge.'.$action, $t->id, ['name' => $t->name]);
        $count = $purger->purge($t, $action);

        if ((int) session('acting_tenant_id') === $t->id && $action === 'total') {
            session()->forget('acting_tenant_id');
        }

        return $action === 'total'
            ? redirect()->route('laravel-crm.tenants.index')->with('ok', 'Tenant dihapus permanen.')
            : back()->with('ok', "{$count} baris dihapus.");
    }
}
