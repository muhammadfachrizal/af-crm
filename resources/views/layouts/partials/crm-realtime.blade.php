{{--
    Realtime lewat WebSocket (protokol Pusher: Laravel Reverb atau Pusher). Aktif bila broadcasting default = reverb / pusher.
    Server mengirim "colekan" ke channel privat pengguna; halaman langsung menyegarkan chat / panggilan.
    Tanpa realtime, halaman tetap memakai polling. pusher-js dimuat dari CDN (ganti dengan salinan sendiri bila perlu).
--}}
@auth
    @php($rt = \VentureDrake\LaravelCrm\Support\Realtime::clientConfig(request()->getHost()))
    @if($rt)
        <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
        <script>
            (function () {
                if (window.CRM_RT || !window.Pusher) return;

                var cfg = @js($rt);
                var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
                var opts = {
                    cluster: cfg.cluster || 'mt1',
                    forceTLS: cfg.scheme === 'https',
                    enabledTransports: ['ws', 'wss'],
                    authEndpoint: @js(url(route('laravel-crm.tc.realtime.auth'))),
                    auth: { headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } }
                };

                if (cfg.conn === 'reverb' || cfg.custom) {
                    opts.wsHost = cfg.host || location.hostname;
                    opts.wsPort = cfg.port;
                    opts.wssPort = cfg.port;
                }

                try {
                    var pusher = new Pusher(cfg.key, opts);
                    window.CRM_RT = true;

                    pusher.subscribe('private-crm.user.' + @js(auth()->id())).bind('ping', function (d) {
                        window.dispatchEvent(new CustomEvent('crm-rt', { detail: d || {} }));
                    });

                    pusher.connection.bind('error', function () { window.CRM_RT = false; });
                    pusher.connection.bind('connected', function () { window.CRM_RT = true; window.dispatchEvent(new CustomEvent('crm-rt-up')); });
                    pusher.connection.bind('unavailable', function () { window.CRM_RT = false; });
                } catch (e) {
                    window.CRM_RT = false;
                }
            })();
        </script>
    @endif
@endauth
