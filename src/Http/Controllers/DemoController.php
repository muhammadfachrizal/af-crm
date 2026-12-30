<?php

namespace VentureDrake\LaravelCrm\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Support\DemoActivator;
use VentureDrake\LaravelCrm\Support\DemoNotifier;

class DemoController
{
    public const INDUSTRIES = ['Perdagangan & Retail', 'Jasa', 'Manufaktur', 'Teknologi', 'Properti', 'Pendidikan', 'Kesehatan', 'Keuangan', 'F&B', 'Lainnya'];

    public const SIZES = ['1-10 orang', '11-50 orang', '51-200 orang', 'Lebih dari 200 orang'];

    public function form()
    {
        abort_unless(config('laravel-crm.demo.enabled'), 404);

        return view('laravel-crm::demo.register', ['industries' => self::INDUSTRIES, 'sizes' => self::SIZES, 'days' => config('laravel-crm.demo.days')]);
    }

    public function register(Request $request)
    {
        abort_unless(config('laravel-crm.demo.enabled'), 404);
        abort_if($request->filled('website'), 422); // jebakan bot

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'company' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{8,}$/'],
            'industry' => ['required', 'in:'.implode(',', self::INDUSTRIES)],
            'company_size' => ['required', 'in:'.implode(',', self::SIZES)],
            'address' => ['required', 'string', 'max:500'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'phone.regex' => 'Nomor telepon tidak valid.',
        ]);

        if ($this->todayCount() >= config('laravel-crm.demo.daily_limit')) {
            return back()->withInput()->withErrors(['email' => 'Kuota pendaftaran demo hari ini sudah penuh. Coba lagi besok.']);
        }

        $token = Str::random(64);
        $data['password'] = Hash::make($data['password']); // tidak pernah disimpan polos
        unset($data['password_confirmation']);

        // disimpan 30 hari agar bisa disetujui manual; link email tetap berlaku 24 jam
        DB::table('crm_demo_pending')->where('email', $data['email'])->orWhere('created_at', '<', now()->subDays(30))->delete();
        DB::table('crm_demo_pending')->insert([
            'token' => hash('sha256', $token), 'email' => $data['email'], 'payload' => json_encode($data), 'ip' => $request->ip(),
            'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // alamat diambil dari APP_URL, bukan header Host yang bisa dipalsukan
        $link = rtrim(config('app.url'), '/').route('laravel-crm.demo.verify', $token, false);

        $mailed = true;

        try {
            Mail::send('laravel-crm::demo.mail-verify', ['name' => $data['name'], 'link' => $link], fn ($m) => $m->to($data['email'])->subject('Aktifkan akun demo Pintrax CRM'));
        } catch (\Throwable $e) {
            report($e);
            $mailed = false; // pendaftaran tetap tersimpan, bisa disetujui manual
        }

        DemoNotifier::send('Pendaftar demo baru (menunggu verifikasi)', [
            'Perusahaan' => $data['company'], 'Nama' => $data['name'], 'Email' => $data['email'], 'Telepon' => $data['phone'],
            'Industri' => $data['industry'], 'Karyawan' => $data['company_size'],
            'Catatan' => $mailed ? null : 'Email verifikasi GAGAL terkirim, setujui manual di Daftar Demo.',
        ]);

        return redirect()->route('laravel-crm.demo.register')->with('sent', $data['email'])->with('mail_failed', ! $mailed);
    }

    /** Halaman konfirmasi. Akun baru dibuat saat tombol ditekan (pemindai link email tidak ikut mengaktifkan). */
    public function verify(string $token)
    {
        return view('laravel-crm::demo.verify', ['token' => $token, 'valid' => (bool) $this->pending($token)]);
    }

    public function activate(Request $request, string $token)
    {
        abort_unless(config('laravel-crm.demo.enabled'), 404);

        return Cache::lock('crm:demo:'.hash('sha256', $token), 60)->block(10, function () use ($request, $token) {
            $pending = $this->pending($token);

            if (! $pending) {
                return redirect()->route('laravel-crm.demo.verify', $token);
            }

            $data = json_decode($pending->payload, true);

            if (DB::table('users')->where('email', $data['email'])->exists()) {
                return redirect()->route('laravel-crm.login');
            }

            if ($this->todayCount() >= config('laravel-crm.demo.daily_limit')) {
                return back()->withErrors(['token' => 'Kuota hari ini sudah penuh. Tekan lagi besok sebelum link kedaluwarsa.']);
            }

            $user = app(DemoActivator::class)->activate($pending, 'Verifikasi email');

            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->route('laravel-crm.dashboard');
        });
    }

    public function requestForm()
    {
        abort_unless(config('laravel-crm.demo.enabled'), 404);

        return view('laravel-crm::demo.request', ['industries' => self::INDUSTRIES, 'sizes' => self::SIZES]);
    }

    public function requestStore(Request $request)
    {
        abort_unless(config('laravel-crm.demo.enabled'), 404);
        abort_if($request->filled('website'), 422);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'company' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{8,}$/'],
            'industry' => ['required', 'in:'.implode(',', self::INDUSTRIES)],
            'company_size' => ['required', 'in:'.implode(',', self::SIZES)],
            'address' => ['required', 'string', 'max:500'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'message' => ['nullable', 'string', 'max:1000'],
        ], ['phone.regex' => 'Nomor telepon tidak valid.', 'preferred_date.after_or_equal' => 'Pilih tanggal hari ini atau sesudahnya.']);

        if (DB::table('crm_demo_requests')->whereDate('created_at', today())->count() >= 100) {
            return back()->withInput()->withErrors(['email' => 'Form sedang penuh. Coba lagi besok.']);
        }

        DB::table('crm_demo_requests')->insert($data + ['status' => 'new', 'ip' => $request->ip(), 'created_at' => now(), 'updated_at' => now()]);

        DemoNotifier::send('Pengajuan demo baru', [
            'Perusahaan' => $data['company'], 'Nama' => $data['name'], 'Email' => $data['email'], 'Telepon' => $data['phone'],
            'Industri' => $data['industry'], 'Alamat' => $data['address'], 'Karyawan' => $data['company_size'], 'Jadwal' => $data['preferred_date'] ?? null, 'Pesan' => $data['message'] ?? null,
        ]);

        return redirect()->route('laravel-crm.demo.request')->with('sent', true);
    }

    protected function pending(string $token): ?object
    {
        return DB::table('crm_demo_pending')->where('token', hash('sha256', $token))->where('expires_at', '>=', now())->first();
    }

    protected function todayCount(): int
    {
        return DB::table('crm_demo_registrations')->whereDate('created_at', today())->count();
    }
}
