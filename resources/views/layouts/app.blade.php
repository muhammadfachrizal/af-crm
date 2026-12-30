<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('laravel-crm::layouts.partials.meta')

        <title>{{ config('app.name') }}{{ ! empty($title ?? null) ? ' - ' . $title : '' }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        {{ \Illuminate\Support\Facades\Vite::useBuildDirectory('vendor/laravel-crm')->withEntryPoints(['resources/css/app.css', 'resources/js/app.js']) }}

        {{-- Flatpickr  --}}
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
        <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
        
        <!-- Styles -->
        @livewireStyles
        @include('laravel-crm::layouts.partials.crm-theme')

        {{-- @include('laravel-crm::layouts.partials.favicon') --}}
        <link rel="icon" type="image/png" href="{{ asset('images/pintrax-icon.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/pintrax-icon.png') }}">
        <link
            rel="stylesheet"
            href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        />

        <script
            src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js">
        </script>
    </head>
    <body class="font-sans antialiased bg-base-200">
    
    <x-mary-nav sticky full-width>
        <x-slot:brand>
            <label for="main-drawer" class="lg:hidden mr-3">
                <x-mary-icon name="o-bars-3" class="cursor-pointer" />
            </label>

            <a
                class="navbar-brand text-2xl font-extrabold"
                href="{{ url(route('laravel-crm.dashboard')) }}"
            >
                <img
                    src="{{ asset('images/company-logo.png') }}"
                    width="190"
                    class="block dark:hidden"
                />

                <img
                    src="{{ asset('images/company-logo.png') }}"
                    width="190"
                    class="hidden dark:inline"
                />
            </a>
        </x-slot:brand>
        
        <x-slot:actions>
            {{--<x-mary-input icon="o-magnifying-glass" placeholder="Search..." />--}}
            {{--<x-mary-button label="Messages" icon="o-envelope" link="###" class="btn-ghost btn-sm" responsive />
            <x-mary-button label="Notifications" icon="o-bell" link="###" class="btn-ghost btn-sm" responsive />--}}
            @php
                $__route = \Illuminate\Support\Facades\Route::currentRouteName();
                $__exportKey = ($__route && preg_match('/^laravel-crm\.([a-z\-]+)\.index$/', $__route, $__m) && \VentureDrake\LaravelCrm\Support\ExportRegistry::has($__m[1])) ? $__m[1] : null;
            @endphp
            @if($__exportKey && auth()->user()->can(\VentureDrake\LaravelCrm\Support\ExportRegistry::all()[$__exportKey]['permission']))
                <x-mary-dropdown label="Export" icon="o-arrow-down-tray" class="btn-ghost btn-sm" right>
                    <x-mary-menu-item title="Excel (.xlsx)" icon="o-table-cells" link="{{ url(route('laravel-crm.export', ['resource' => $__exportKey, 'format' => 'xlsx'])) }}" external />
                    <x-mary-menu-item title="CSV" icon="o-document-text" link="{{ url(route('laravel-crm.export', ['resource' => $__exportKey, 'format' => 'csv'])) }}" external />
                    <x-mary-menu-item title="Cetak / PDF" icon="o-printer" link="{{ url(route('laravel-crm.export', ['resource' => $__exportKey, 'format' => 'print'])) }}" external />
                </x-mary-dropdown>
                <script>
                    // Saat link Export diklik, ambil filter/pencarian/urutan yang SEDANG aktif di komponen Livewire
                    // (tidak harus ada di URL) lalu tambahkan ke link export.
                    (function () {
                        if (window.__crmExportBound) return;
                        window.__crmExportBound = true;

                        var SKIP = ['layout', 'showFilters', 'page', 'paginators', 'perPage'];

                        function put(params, key, val) {
                            if (val === null || val === undefined || val === '' || typeof val === 'boolean') return;
                            if (Array.isArray(val)) {
                                val.forEach(function (v) {
                                    if (v !== null && v !== '' && typeof v !== 'object') params.append(key + '[]', v);
                                });
                                return;
                            }
                            if (typeof val === 'object') {
                                Object.keys(val).forEach(function (k) { put(params, key + '[' + k + ']', val[k]); });
                                return;
                            }
                            params.set(key, val);
                        }

                        document.addEventListener('click', function (e) {
                            var a = e.target.closest('a[href*="/export/"]');
                            if (!a) return;

                            var url = new URL(a.href, window.location.origin);
                            var params = new URLSearchParams(window.location.search);

                            try {
                                if (window.Livewire && Livewire.all) {
                                    Livewire.all().forEach(function (c) {
                                        var data = c.ephemeral || c.canonical || {};
                                        Object.keys(data).forEach(function (k) {
                                            if (SKIP.indexOf(k) === -1) put(params, k, data[k]);
                                        });
                                    });
                                }
                            } catch (err) { /* abaikan: tetap pakai query URL */ }

                            url.search = params.toString();
                            a.href = url.toString();
                        }, true);
                    })();
                </script>
            @endif
            @canany(['create crm leads', 'create crm people', 'create crm quotes', 'create crm tasks'])
                <x-mary-dropdown label="Buat" icon="o-plus" class="btn-primary btn-sm text-white" right>
                    @can('create crm leads')<x-mary-menu-item title="Lead" link="{{ url(route('laravel-crm.leads.create')) }}" />@endcan
                    @can('create crm people')<x-mary-menu-item title="Kontak" link="{{ url(route('laravel-crm.people.create')) }}" />@endcan
                    @can('create crm quotes')<x-mary-menu-item title="Penawaran" link="{{ url(route('laravel-crm.quotes.create')) }}" />@endcan
                    @can('create crm tasks')<x-mary-menu-item title="Tugas" link="{{ url(route('laravel-crm.tasks.create')) }}" />@endcan
                </x-mary-dropdown>
            @endcanany
            <div class="crm-greet" wire:ignore x-data="{ now: new Date() }" x-init="setInterval(() => now = new Date(), 1000)">
                <span class="text-sm font-semibold">
                    <span x-text="'Selamat ' + (now.getHours() < 11 ? 'pagi' : now.getHours() < 15 ? 'siang' : now.getHours() < 18 ? 'sore' : 'malam')"></span>, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}
                </span>
                <span class="text-xs opacity-60" x-text="now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short' }) + ' · ' + now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })"></span>
            </div>
            <livewire:crm-chat-fab />
            <livewire:crm-notification-bell />
            <x-mary-theme-toggle class="btn btn-ghost" />
            @if (class_exists('\Laravel\Jetstream\Jetstream') && Laravel\Jetstream\Jetstream::managesProfilePhotos())
                <x-mary-avatar :image="auth()->user()->profile_photo_url" alt="{{ Auth::user()->name }}" />
            @else    
            <x-mary-dropdown label="{{ auth()->user()->name }}" class="btn-neutral btn-sm" right>
                @if(Route::has('profile.show'))
                    <x-mary-menu-item href="{{ route('profile.show') }}" title="{{ __('Profile') }} ({{ __('Host') }})" />
                @else
                    <x-mary-menu-item href="{{ route('laravel-crm.profile') }}" title="{{ ucfirst(__('laravel-crm::lang.profile')) }}" />
                @endif
              {{--  @if (class_exists('\Laravel\Jetstream\Jetstream') && Laravel\Jetstream\Jetstream::hasApiFeatures())
                    <x-mary-menu-item href="{{ route('api-tokens.index') }}" title="{{ __('API Tokens') }}" />
                @endif--}}
                    <x-mary-menu-separator />
                    <form method="POST" action="{{ route('laravel-crm.logout') }}" x-data>
                        @csrf
                        <x-mary-menu-item href="{{ route('laravel-crm.logout') }}" @click.prevent="$root.submit();"  title="{{ __('Log Out') }}" />
                    </form>
            </x-mary-dropdown>
            @endif    
        </x-slot:actions>
    </x-mary-nav>
    
    <x-mary-main with-nav full-width>
        
       <x-slot:sidebar drawer="main-drawer" collapsible class="crm-sidebar bg-base-200">
            @include('laravel-crm::layouts.partials.crm-sidebar')
        </x-slot:sidebar>
        <x-slot:content>
            <!-- Page Heading -->
            @if (isset($header))
                {{ $header }}
            @endif
            @if(session('impersonator_id'))
                <div class="alert alert-info mb-4 flex flex-wrap justify-between items-center gap-2">
                    <span>Anda login sebagai <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }}). Semua tindakan tercatat di audit log.</span>
                    <form method="POST" action="{{ url(route('laravel-crm.tenants.impersonate.stop')) }}">
                        @csrf
                        <button class="btn btn-sm">Kembali ke Super Admin</button>
                    </form>
                </div>
            @endif
            @if(\VentureDrake\LaravelCrm\Support\CurrentTenant::isActingAsOther())
                <div class="alert alert-warning mb-4 flex justify-between items-center">
                    <span>Anda bekerja sebagai tenant <strong>{{ optional(\VentureDrake\LaravelCrm\Models\Tenant::find(\VentureDrake\LaravelCrm\Support\CurrentTenant::id()))->name }}</strong>. Data yang Anda buat akan menjadi milik tenant ini.</span>
                    <form method="POST" action="{{ url(route('laravel-crm.tenants.leave')) }}">
                        @csrf
                        <button class="btn btn-sm">Kembali ke tenant saya</button>
                    </form>
                </div>
            @endif

            {{ $slot ?? null }}
        </x-slot:content>
    </x-mary-main>
    
    <x-mary-toast />

    @stack('modals')
    <script>
        document.addEventListener('livewire:init', function () {
            if (!window.Livewire || !Livewire.hook) return;
            Livewire.hook('request', function (ctx) {
                ctx.fail(function (f) {
                    if (f.status === 401 || f.status === 419) { f.preventDefault(); window.location.reload(); return; }
                    if (f.status === 403) {
                        f.preventDefault();
                        var d = document.createElement('div');
                        d.className = 'alert alert-warning shadow-lg';
                        d.style.cssText = 'position:fixed;left:50%;bottom:1.25rem;transform:translateX(-50%);z-index:70;max-width:90vw';
                        d.textContent = 'Aksi tidak diizinkan (atau sesi berubah). Muat ulang halaman bila perlu.';
                        document.body.appendChild(d);
                        setTimeout(function () { d.remove(); }, 5000);
                    }
                });
            });
        });
    </script>
    
    @include('laravel-crm::layouts.partials.crm-realtime')
    @include('laravel-crm::layouts.partials.crm-calls')

    @livewireScripts
    @stack('livewire-js')
    </body>
</html>
