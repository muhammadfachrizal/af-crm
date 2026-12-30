<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Akses Berakhir - Pintrax CRM</title>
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
<style>.card{max-width:520px;text-align:center}.hero{padding:40px}.icon{width:76px;height:76px;margin:0 auto 16px;border-radius:50%;background:rgba(255,255,255,.14);display:flex;align-items:center;justify-content:center;font-size:36px}.body{padding:32px;display:grid;gap:16px;justify-items:center}</style>
</head>
<body>
<main class="card">
    <section class="hero">
        <div class="icon">⏳</div>
        <h1>{{ $tenant?->is_demo ? 'Masa demo sudah berakhir' : 'Akses dinonaktifkan' }}</h1>
    </section>
    <section class="body">
        <p class="muted">
            {{ $tenant?->name }}@if($tenant?->expires_at) · berlaku sampai {{ $tenant->expires_at->translatedFormat('d F Y') }}@endif<br>
            {{ $tenant?->is_demo ? 'Terima kasih sudah mencoba. Data Anda masih tersimpan; hubungi kami untuk melanjutkan.' : 'Hubungi administrator untuk mengaktifkan kembali.' }}
        </p>
        @if(config('laravel-crm.crm_owner'))
            <a class="btn" href="mailto:{{ config('laravel-crm.crm_owner') }}?subject={{ rawurlencode('Lanjut berlangganan: '.($tenant?->name ?? '')) }}">Hubungi kami</a>
        @endif
        <form method="POST" action="{{ url(route('laravel-crm.logout')) }}">@csrf<button class="btn btn-light">Keluar</button></form>
        @if(session()->has('impersonator_id'))
            <form method="POST" action="{{ url(route('laravel-crm.tenants.impersonate.stop')) }}">@csrf<button class="btn btn-light">Kembali ke Super Admin</button></form>
        @endif
    </section>
</main>
</body>
</html>
