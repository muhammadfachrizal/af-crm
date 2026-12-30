<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Aktivasi Akun - Pintrax CRM</title>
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
<style>.card{max-width:520px}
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
    <section class="form">
        @if($valid)
            <h2>Satu langkah lagi</h2>
            <p class="muted" style="margin:12px 0 20px">Email Anda terverifikasi lewat link ini. Tekan tombol untuk menyiapkan akun demo.</p>
            @error('token')<div class="err">{{ $message }}</div>@enderror
            <form method="POST" action="{{ url(route('laravel-crm.demo.activate', $token)) }}">
                @csrf
                <button class="btn" style="width:100%" onclick="this.textContent='Menyiapkan akun...'">Aktifkan akun saya</button>
            </form>
        @else
            <h2>Link tidak berlaku</h2>
            <p class="muted" style="margin:12px 0 20px">Link sudah dipakai atau lewat 24 jam.</p>
            <a class="btn" href="{{ url(route('laravel-crm.demo.register')) }}">Daftar ulang</a>
        @endif
    </section>
</main>
</body>
</html>
