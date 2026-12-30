
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name') ? config('app.name').' - ' : '' }} Login</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">

    <link rel="icon" type="image/png" href="{{ asset('images/pintrax-icon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/pintrax-icon.png') }}">

    {{ \Illuminate\Support\Facades\Vite::useBuildDirectory('vendor/laravel-crm')->withEntryPoints(['resources/css/app.css', 'resources/js/app.js']) }}

    @livewireStyles
    @include('laravel-crm::layouts.partials.crm-theme')

    <style>
* {
    font-family: 'Inter', sans-serif;
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    background: #eef3f1;
}

.pintrax-login {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px;
    background:
        radial-gradient(circle at 10% 10%, rgba(15,118,110,.07), transparent 30%),
        #eef3f1;
}

/* SPLIT CARD */
.pintrax-brand,
.pintrax-auth {
    width: 50%;
    min-height: 680px;
    max-width: 610px;
    position: relative;
}

/* LEFT PANEL */
.pintrax-brand {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    overflow: hidden;
    padding: 55px 52px;
    color: #fff;
    background: linear-gradient(145deg, #0F172A 0%, #123B42 55%, #0F766E 100%);
    border-radius: 20px 0 0 20px;
    box-shadow: 0 25px 65px rgba(20, 55, 47, .12);
}

.pintrax-brand::before {
    content: "";
    position: absolute;
    width: 480px;
    height: 480px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 50%;
    top: -180px;
    right: -180px;
}

.pintrax-brand::after {
    content: "";
    position: absolute;
    width: 350px;
    height: 350px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 50%;
    bottom: -160px;
    left: -130px;
}

.brand-content,
.brand-header,
.brand-footer {
    position: relative;
    z-index: 1;
}

.brand-name {
    font-size: 25px;
    font-weight: 800;
    letter-spacing: 3px;
    color: #fff;
}

.brand-tagline {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border: 1px solid rgba(255,255,255,.2);
    border-radius: 30px;
    background: rgba(255,255,255,.08);
    color: #d1fae5;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.brand-heading {
    max-width: 550px;
    margin-top: 35px;
    font-size: clamp(34px, 3.5vw, 46px);
    line-height: 1.2;
    font-weight: 800;
    letter-spacing: -1.5px;
}

.brand-description {
    max-width: 450px;
    margin-top: 22px;
    color: rgba(255,255,255,.72);
    font-size: 14px;
    line-height: 1.9;
}

.brand-features {
    display: grid;
    gap: 18px;
    margin-top: 38px;
}

.brand-feature {
    display: flex;
    align-items: center;
    gap: 13px;
    color: rgba(255,255,255,.9);
    font-size: 13px;
}

.brand-feature-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    flex-shrink: 0;
    border-radius: 10px;
    background: rgba(255,255,255,.12);
    color: #99f6e4;
    font-size: 17px;
}

.brand-footer {
    color: rgba(255,255,255,.5);
    font-size: 12px;
}

/* RIGHT PANEL */
.pintrax-auth {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 55px 60px;
    background: #fff;
    border-radius: 0 20px 20px 0;
    box-shadow: 0 25px 65px rgba(20, 55, 47, .12);
}

.auth-content {
    width: 100%;
    max-width: 390px;
    margin: auto;
}

.auth-logo {
    display: flex;
    justify-content: center;
    margin-bottom: 32px;
}

.auth-logo img {
    display: block;
    width: auto;
    max-width: 190px;
    max-height: 75px;
    object-fit: contain;
}

.auth-heading {
    margin-bottom: 8px;
    color: #172f2b;
    font-size: 27px;
    font-weight: 700;
    letter-spacing: -.7px;
}

.auth-description {
    margin-bottom: 30px;
    color: #84918d;
    font-size: 14px;
    line-height: 1.7;
}

.auth-form {
    width: 100%;
}

.auth-footer {
    margin-top: 32px;
    color: #a0aaa7;
    font-size: 12px;
    text-align: center;
}

/* TABLET */
@media (max-width: 1000px) {
    .pintrax-login {
        padding: 24px;
    }

    .pintrax-brand,
    .pintrax-auth {
        min-height: 640px;
    }

    .pintrax-brand {
        padding: 42px 32px;
    }

    .pintrax-auth {
        padding: 42px 32px;
    }
}

/* MOBILE */
@media (max-width: 760px) {
    .pintrax-login {
        min-height: 100vh;
        padding: 18px;
        display: block;
    }

    .pintrax-brand {
        display: none;
    }

    .pintrax-auth {
        width: 100%;
        max-width: 480px;
        min-height: calc(100vh - 36px);
        margin: 0 auto;
        padding: 40px 28px;
        border-radius: 20px;
    }

    .auth-logo {
        margin-bottom: 28px;
    }
}

@media (max-width: 480px) {
    .pintrax-auth {
        padding: 35px 22px;
    }
}
    </style>
</head>

<body>
    <main class="pintrax-login">

        <!-- LEFT: BRANDING -->
        <section class="pintrax-brand">

            <div class="brand-header">
                <div class="brand-name">PINTRAX</div>
            </div>

            <div class="brand-content">
                <div class="brand-tagline">
                    <span>●</span>
                    Customer Relationship Management
                </div>

                <h1 class="brand-heading">
                    Manage your business.
                    <br>
                    Build better relationships.
                </h1>

                <p class="brand-description">
                    Manage your customers, track your sales activities,
                    and grow your business with one integrated CRM platform.
                </p>

                <div class="brand-features">
                    <div class="brand-feature">
                        <span class="brand-feature-icon">◎</span>
                        <span>Centralized customer management</span>
                    </div>

                    <div class="brand-feature">
                        <span class="brand-feature-icon">↗</span>
                        <span>Monitor sales and business performance</span>
                    </div>

                    <div class="brand-feature">
                        <span class="brand-feature-icon">✓</span>
                        <span>Manage your workflow efficiently</span>
                    </div>
                </div>
            </div>

            <div class="brand-footer">
                {{-- &copy; {{ date('Y') }} Pintrax. All rights reserved. --}}
            </div>

        </section>

        <!-- RIGHT: LOGIN -->
        <section class="pintrax-auth">

            <div class="auth-content">

                <div class="auth-logo">
                    <img
                        src="{{ asset('images/company-logo-dark.png') }}"
                        alt="Pintrax"
                    >
                </div>

                <h2 class="auth-heading">Welcome back!</h2>

                <p class="auth-description">
                    Sign in to your Pintrax account to continue.
                </p>

                <div class="auth-form">
                    {{ $slot }}
                    @if(config('laravel-crm.demo.enabled') && \Illuminate\Support\Facades\Route::has('laravel-crm.demo.register'))
                        <p style="margin-top:18px;text-align:center;font-size:13px;color:#84918d">
                            <a href="{{ url(route('laravel-crm.demo.register')) }}" style="color:#0f766e;font-weight:600">Coba gratis</a>
                            &nbsp;·&nbsp;
                            <a href="{{ url(route('laravel-crm.demo.request')) }}" style="color:#0f766e;font-weight:600">Ajukan demo</a>
                        </p>
                    @endif
                </div>

                <div class="auth-footer">
                    &copy; {{ date('Y') }} Pintrax CRM
                    <span style="margin: 0 8px;">|</span>
                    All rights reserved.
                </div>

            </div>

            {{-- <div style="position: fixed; right: 20px; bottom: 18px;">
                <x-mary-theme-toggle class="btn btn-ghost btn-sm" />
            </div> --}}

        </section>

    </main>

    <x-mary-toast />
    @livewireScripts
</body>
</html>