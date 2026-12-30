<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Ajukan Demo - Pintrax CRM</title>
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
        <h1>Ajukan demo</h1>
        <p>Tim kami akan menghubungi Anda untuk presentasi sesuai kebutuhan bisnis.</p>
    </section>
    <section class="form">
        @if(session('sent'))
            <h2>Terima kasih!</h2>
            <p class="muted" style="margin:12px 0 20px">Pengajuan sudah kami terima. Kami akan menghubungi Anda.</p>
            <a class="btn" href="{{ url(route('laravel-crm.demo.register')) }}">Sambil menunggu, coba gratis</a>
        @else
            <h2>Jadwalkan presentasi</h2>
            <p class="muted">Mau langsung mencoba? <a href="{{ url(route('laravel-crm.demo.register')) }}">Daftar akun demo</a></p>
            <form method="POST" action="{{ url(route('laravel-crm.demo.request.store')) }}">
                @csrf
                <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off">
                <div class="grid">
                    @foreach([['name', 'Nama lengkap', 'text', true], ['company', 'Nama perusahaan', 'text', true], ['email', 'Email', 'email', true], ['phone', 'No. WhatsApp', 'tel', true], ['preferred_date', 'Tanggal yang diinginkan', 'date', false]] as [$field, $label, $type, $required])
                        <div>
                            <label for="{{ $field }}">{{ $label }}</label>
                            <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field) }}" @required($required)>
                            @error($field)<div class="err">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                    <div>
                        <label for="industry">Industri</label>
                        <select id="industry" name="industry" required>
                            <option value="">Pilih...</option>
                            @foreach($industries as $o)<option @selected(old('industry') === $o)>{{ $o }}</option>@endforeach
                        </select>
                        @error('industry')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="company_size">Jumlah karyawan</label>
                        <select id="company_size" name="company_size" required>
                            <option value="">Pilih...</option>
                            @foreach($sizes as $o)<option @selected(old('company_size') === $o)>{{ $o }}</option>@endforeach
                        </select>
                        @error('company_size')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="full">
                        <label for="address">Alamat perusahaan</label>
                        <textarea id="address" name="address" rows="2" required>{{ old('address') }}</textarea>
                        @error('address')<div class="err">{{ $message }}</div>@enderror
                    </div>
                    <div class="full">
                        <label for="message">Kebutuhan Anda (opsional)</label>
                        <textarea id="message" name="message" rows="3" maxlength="1000">{{ old('message') }}</textarea>
                    </div>
                </div>
                <button class="btn" style="width:100%">Kirim pengajuan</button>
            </form>
        @endif
    </section>
</main>
</body>
</html>
