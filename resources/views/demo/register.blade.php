<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Coba Gratis - Pintrax CRM</title>
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">
<style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Inter',system-ui,sans-serif;background:#eef3f1;color:#172f2b;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
    .card{background:#fff;border-radius:20px;box-shadow:0 25px 65px rgba(20,55,47,.12);overflow:hidden;width:100%}
    .hero{color:#fff;background:linear-gradient(145deg,#0f172a 0%,#123b42 55%,#0f766e 100%);padding:48px 40px}
    .brand{font-weight:800;letter-spacing:3px;font-size:22px}
    .btn{display:inline-block;border:0;border-radius:10px;padding:13px 22px;font:600 14px inherit;cursor:pointer;background:#0f766e;color:#fff;text-decoration:none}
    .btn:hover{background:#0b5f59}
    .btn-light{background:#eef3f1;color:#172f2b}
    .muted{color:#6b7a76;font-size:14px;line-height:1.7}
</style>
<style>.card{max-width:1080px;display:grid;grid-template-columns:5fr 7fr}
.hero{display:flex;flex-direction:column;justify-content:center;gap:18px}
.hero h1{font-size:36px;line-height:1.2}
.hero li{list-style:none;margin-top:12px;font-size:14px;opacity:.9}
.form{padding:40px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:22px 0}
.full{grid-column:1/-1}
label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
input,select,textarea{width:100%;border:1px solid #d5dedb;border-radius:10px;padding:11px 12px;font:14px inherit;background:#fff;color:#172f2b}
input:focus,select:focus,textarea:focus{outline:2px solid #0f766e;border-color:transparent}
.err{color:#b42318;font-size:12px;margin-top:4px}
.hp{position:absolute;left:-9999px}
@media(max-width:860px){.card{grid-template-columns:1fr}.hero{padding:28px}.hero ul{display:none}.form{padding:24px}.grid{grid-template-columns:1fr}}</style>
</head>
<body>
<main class="card">
    <section class="hero">
        <div class="brand">PINTRAX</div>
        <h1>Coba gratis {{ $days }} hari</h1>
        <p>Akun dan data perusahaan Anda terpisah sendiri, sudah berisi data contoh.</p>
        <ul><li>✓ Lead, deal, dan penawaran</li><li>✓ Invoice dan piutang</li><li>✓ Kunjungan dan absensi tim</li><li>✓ Tanpa kartu kredit</li></ul>
    </section>
    <section class="form">
        @if(session('sent'))
            <h2>Cek email Anda</h2>
            @if(session('mail_failed'))
                <p class="muted" style="margin:12px 0 20px">Pendaftaran <b>{{ session('sent') }}</b> sudah kami terima, tetapi email belum bisa dikirim. Tim kami akan mengaktifkan akun Anda dan menghubungi Anda.</p>
            @else
                <p class="muted" style="margin:12px 0 20px">Link aktivasi dikirim ke <b>{{ session('sent') }}</b> dan berlaku 24 jam. Periksa juga folder spam. Email tidak masuk? Tim kami bisa mengaktifkannya secara manual.</p>
            @endif
        @else
        <h2>Buat akun demo</h2>
        <p class="muted">Sudah punya akun? <a href="{{ url(route('laravel-crm.login')) }}">Masuk</a></p>
        <form method="POST" action="{{ url(route('laravel-crm.demo.store')) }}">
            @csrf
            <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off">
            <div class="grid">
                @foreach([['name', 'Nama lengkap', 'text'], ['company', 'Nama perusahaan', 'text'], ['email', 'Email kerja', 'email'], ['phone', 'No. telepon / WhatsApp', 'tel']] as [$field, $label, $type])
                    <div>
                        <label for="{{ $field }}">{{ $label }}</label>
                        <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field) }}" required>
                        @error($field)<div class="err">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                @foreach([['industry', 'Industri', $industries], ['company_size', 'Jumlah karyawan', $sizes]] as [$field, $label, $options])
                    <div>
                        <label for="{{ $field }}">{{ $label }}</label>
                        <select id="{{ $field }}" name="{{ $field }}" required>
                            <option value="">Pilih...</option>
                            @foreach($options as $o)<option @selected(old($field) === $o)>{{ $o }}</option>@endforeach
                        </select>
                        @error($field)<div class="err">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <div class="full">
                    <label for="address">Alamat perusahaan</label>
                    <textarea id="address" name="address" rows="2" required>{{ old('address') }}</textarea>
                    @error('address')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="password">Kata sandi</label>
                    <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password">
                    @error('password')<div class="err">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="password_confirmation">Ulangi kata sandi</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password">
                </div>
            </div>
            <button class="btn" style="width:100%" onclick="if(this.form.checkValidity()){this.textContent='Menyiapkan akun...';}">Mulai demo gratis</button>
        </form>
        <p class="muted" style="margin-top:16px;text-align:center">Butuh presentasi dulu? <a href="{{ url(route('laravel-crm.demo.request')) }}">Ajukan demo</a></p>
        @endif
    </section>
</main>
</body>
</html>
