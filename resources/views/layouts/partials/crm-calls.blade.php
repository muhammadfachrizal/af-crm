{{--
    Panggilan suara antar pengguna (WebRTC) untuk web.
    - Sinyal (offer/answer/ICE) lewat endpoint JSON bersesi dengan polling; suara mengalir langsung antar perangkat.
    - Butuh HTTPS (atau localhost) agar browser mengizinkan mikrofon. Jaringan yang memblokir koneksi langsung butuh TURN
      (config laravel-crm.calls.turn_urls / turn_secret).
    - Menutup / pindah halaman saat tersambung memutus panggilan.
--}}
@auth
@if(\VentureDrake\LaravelCrm\Support\TenantModules::enabled('team_chat'))
    <div id="crm-call-incoming" style="display:none; position:fixed; inset:0; z-index:60; align-items:center; justify-content:center; background:rgba(0,0,0,.55);">
        <div class="card bg-base-100 shadow-2xl" style="width:min(92vw,22rem);">
            <div class="card-body items-center text-center gap-2">
                <div class="w-16 h-16 rounded-full bg-primary/15 text-primary flex items-center justify-center text-2xl font-bold" id="crm-call-in-avatar">?</div>
                <div class="font-bold text-lg" id="crm-call-in-name">-</div>
                <div class="text-sm opacity-70">Panggilan suara masuk…</div>
                <div class="flex gap-3 mt-3 w-full">
                    <button type="button" class="btn btn-error text-white flex-1" onclick="window.crmCall.decline()">Tolak</button>
                    <button type="button" class="btn btn-success text-white flex-1" onclick="window.crmCall.accept()">Terima</button>
                </div>
            </div>
        </div>
    </div>

    <div id="crm-call-panel" style="display:none; position:fixed; left:1rem; bottom:1rem; z-index:60;" class="card bg-base-100 shadow-2xl border border-base-300">
        <div class="card-body p-4 gap-2" style="min-width:15rem;">
            <div class="font-semibold truncate" id="crm-call-name">-</div>
            <div class="text-sm opacity-70" id="crm-call-status">Memanggil…</div>
            <div class="flex gap-2 mt-1">
                <button type="button" class="btn btn-sm btn-ghost border border-base-300 flex-1" id="crm-call-mute" onclick="window.crmCall.toggleMute()">Bisukan</button>
                <button type="button" class="btn btn-sm btn-error text-white flex-1" onclick="window.crmCall.hangup()">Akhiri</button>
            </div>
        </div>
    </div>
    <audio id="crm-call-audio" autoplay playsinline></audio>

    <script id="crm-calls-js">
        (function () {
            if (window.crmCall) return;

            var U = {
                ice: @js(url(route('laravel-crm.tc.calls.ice'))),
                poll: @js(url(route('laravel-crm.tc.calls.poll'))),
                start: @js(url(route('laravel-crm.tc.calls.start'))),
                accept: @js(url(route('laravel-crm.tc.calls.accept', '__ID__'))),
                decline: @js(url(route('laravel-crm.tc.calls.decline', '__ID__'))),
                end: @js(url(route('laravel-crm.tc.calls.end', '__ID__'))),
                signal: @js(url(route('laravel-crm.tc.calls.signal', '__ID__')))
            };
            var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

            function api(url, method, body) {
                return fetch(url, {
                    method: method || 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: body ? JSON.stringify(body) : undefined
                }).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (d) {
                        if (!r.ok) { throw new Error(d.message || ('HTTP ' + r.status)); }
                        return d.data;
                    });
                });
            }
            function withId(tpl, id) { return tpl.replace('__ID__', encodeURIComponent(id)); }
            function $(id) { return document.getElementById(id); }

            var st = { phase: 'idle', call: null, name: '', pc: null, local: null, lastSig: 0, role: null,
                       queue: [], muted: false, connectedAt: 0, pollT: null, idleT: null, tickT: null, ringT: null, ac: null,
                       gotOffer: false, ending: false, gen: 0, busyC: false, dirtyC: false, busyI: false, dirtyI: false, ice: [] };

            // ------------------------------------------------------------ tampilan
            function render() {
                var incoming = st.phase === 'ringing-in';
                $('crm-call-incoming').style.display = incoming ? 'flex' : 'none';
                $('crm-call-in-name').textContent = st.name;
                $('crm-call-in-avatar').textContent = (st.name || '?').charAt(0).toUpperCase();

                var inCall = ['calling', 'connecting', 'connected'].indexOf(st.phase) >= 0;
                $('crm-call-panel').style.display = inCall ? 'block' : 'none';
                $('crm-call-name').textContent = st.name;

                var label = { calling: 'Memanggil…', connecting: 'Menyambungkan…', connected: 'Tersambung · ' + fmt() }[st.phase] || '';
                $('crm-call-status').textContent = label;
                $('crm-call-mute').textContent = st.muted ? 'Aktifkan suara' : 'Bisukan';
            }
            function fmt() {
                var s = Math.max(0, Math.floor((Date.now() - st.connectedAt) / 1000));
                return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
            }

            // ------------------------------------------------------------ nada dering (WebAudio, tanpa file)
            function beep() {
                try {
                    st.ac = st.ac || new (window.AudioContext || window.webkitAudioContext)();
                    var o = st.ac.createOscillator(), g = st.ac.createGain();
                    o.frequency.value = 440; g.gain.value = 0.08;
                    o.connect(g); g.connect(st.ac.destination);
                    o.start(); o.stop(st.ac.currentTime + 0.35);
                } catch (e) {}
            }
            function ring(on) {
                clearInterval(st.ringT);
                if (on) { beep(); st.ringT = setInterval(beep, 1600); }
            }

            // ------------------------------------------------------------ WebRTC
            function mic() {
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    return Promise.reject(new Error('Panggilan suara butuh HTTPS (atau localhost) dan browser yang mendukung mikrofon.'));
                }
                return navigator.mediaDevices.getUserMedia({ audio: true, video: false });
            }

            function buildPc(g) {
                return api(U.ice).then(function (d) {
                    if (g !== st.gen || !st.local) return; // sudah dibatalkan selagi menunggu
                    var pc = new RTCPeerConnection({ iceServers: d.ice_servers || [] });
                    st.pc = pc;
                    st.local.getTracks().forEach(function (t) { pc.addTrack(t, st.local); });
                    pc.ontrack = function (e) {
                        var a = $('crm-call-audio');
                        a.srcObject = e.streams[0];
                        var p = a.play(); if (p && p.catch) p.catch(function () {});
                    };
                    pc.onicecandidate = function (e) {
                        if (!e.candidate || !st.call) return;
                        st.ice.push(e.candidate.toJSON());
                        if (st.ice.length > 1) return; // sudah ada pengiriman terjadwal
                        setTimeout(function () {
                            var batch = st.ice.splice(0);
                            if (g === st.gen && st.call && batch.length) signal('ice', JSON.stringify(batch));
                        }, 250);
                    };
                    pc.onconnectionstatechange = function () {
                        if (pc.connectionState === 'connected' && st.phase !== 'connected') {
                            st.phase = 'connected'; st.connectedAt = Date.now(); render();
                            st.tickT = setInterval(render, 1000);
                        } else if (pc.connectionState === 'failed') {
                            alert('Sambungan suara gagal. Jaringan mungkin memblokir koneksi langsung (perlu server TURN).');
                            hangup();
                        }
                    };
                });
            }

            function signal(type, payload) {
                return api(withId(U.signal, st.call.id), 'POST', { type: type, payload: payload }).catch(function () {});
            }

            function flushQueue() {
                var q = st.queue.splice(0);
                q.forEach(function (c) { st.pc.addIceCandidate(c).catch(function () {}); });
            }

            function handleSignal(s) {
                var data; try { data = JSON.parse(s.payload); } catch (e) { return Promise.resolve(); }

                if (s.type === 'offer' && st.role === 'callee' && !st.gotOffer) {
                    st.gotOffer = true;
                    return st.pc.setRemoteDescription(data)
                        .then(function () { flushQueue(); return st.pc.createAnswer(); })
                        .then(function (a) { return st.pc.setLocalDescription(a).then(function () { return signal('answer', JSON.stringify(a)); }); });
                }
                if (s.type === 'answer' && st.role === 'caller') {
                    return st.pc.setRemoteDescription(data).then(flushQueue);
                }
                if (s.type === 'ice') {
                    [].concat(data).forEach(function (c) {
                        if (st.pc.remoteDescription) { st.pc.addIceCandidate(c).catch(function () {}); }
                        else { st.queue.push(c); }
                    });
                }
                return Promise.resolve();
            }

            // ------------------------------------------------------------ sinkron status (dipicu WebSocket)
            function pollCall() {
                if (!st.call || !st.pc) return;              // sinyal jangan diambil sebelum PeerConnection siap
                if (st.busyC) { st.dirtyC = true; return; }  // jangan menumpuk request
                st.busyC = true;
                var g = st.gen;
                api(U.poll + '?call_id=' + encodeURIComponent(st.call.id) + '&after_id=' + st.lastSig).then(function (d) {
                    if (g !== st.gen) return;
                    if (!d.call || ['ringing', 'accepted'].indexOf(d.call.status) < 0) {
                        var why = d.call ? d.call.status : 'ended';
                        var calling = st.phase === 'calling';
                        cleanup();
                        if (calling && why === 'declined') alert('Panggilan ditolak.');
                        if (calling && why === 'missed') alert('Tidak dijawab.');
                        return;
                    }
                    if (st.role === 'caller' && d.call.status === 'accepted' && st.phase === 'calling') { st.phase = 'connecting'; render(); }
                    var chain = Promise.resolve();
                    (d.signals || []).forEach(function (s) {
                        st.lastSig = Math.max(st.lastSig, s.id);
                        chain = chain.then(function () { return g === st.gen ? handleSignal(s) : null; });
                    });
                    return chain;
                }).catch(function () {}).then(function () {
                    st.busyC = false;
                    if (st.dirtyC) { st.dirtyC = false; pollCall(); }
                });
            }

            function pollIdle() {
                if (st.phase !== 'idle' && st.phase !== 'ringing-in') return;
                if (st.busyI) { st.dirtyI = true; return; }
                st.busyI = true;
                api(U.poll).then(function (d) {
                    if (d.incoming && st.phase === 'idle') {
                        st.phase = 'ringing-in'; st.call = { id: d.incoming.id }; st.name = d.incoming.caller_name || 'Rekan'; st.role = 'callee';
                        render(); ring(true);
                    } else if (!d.incoming && st.phase === 'ringing-in') {
                        ring(false); st.phase = 'idle'; st.call = null; render(); // penelepon membatalkan / tak terjawab
                    }
                }).catch(function () {}).then(function () {
                    st.busyI = false;
                    if (st.dirtyI) { st.dirtyI = false; pollIdle(); }
                });
            }

            // Cadangan selama panggilan: rapat hanya bila WebSocket mati.
            function watchCall() {
                clearTimeout(st.pollT);
                var g = st.gen;
                st.pollT = setTimeout(function () {
                    if (g !== st.gen) return;
                    pollCall(); watchCall();
                }, window.CRM_RT ? 5000 : 1500);
            }

            // ------------------------------------------------------------ aksi
            function stopTracks(stream) { if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); }
            function endRemote(id) { api(withId(U.end, id), 'POST').catch(function () {}); }

            function start(userId, name) {
                if (st.phase !== 'idle') { alert('Kamu sedang dalam panggilan.'); return; }
                var g = ++st.gen;
                st.name = name; st.role = 'caller'; st.gotOffer = false; st.lastSig = 0; st.phase = 'calling'; render();
                mic().then(function (stream) {
                    if (g !== st.gen) return stopTracks(stream);
                    st.local = stream;
                    return api(U.start, 'POST', { user_id: userId }).then(function (c) {
                        if (g !== st.gen) return endRemote(c.id); // diakhiri sebelum server membalas
                        st.call = c;
                        return buildPc(g).then(function () {
                            if (g !== st.gen) return;
                            return st.pc.createOffer({ offerToReceiveAudio: true }).then(function (offer) {
                                return st.pc.setLocalDescription(offer).then(function () { return signal('offer', JSON.stringify(offer)); });
                            }).then(function () { if (g === st.gen) { pollCall(); watchCall(); } });
                        });
                    });
                }).catch(function (e) {
                    if (g !== st.gen) return;
                    hangup();
                    alert(e.message || 'Tidak bisa memulai panggilan.');
                });
            }

            function accept() {
                if (st.phase !== 'ringing-in') return;
                ring(false);
                var g = ++st.gen, id = st.call.id;
                st.phase = 'connecting'; st.lastSig = 0; st.gotOffer = false; render();
                mic().then(function (stream) {
                    if (g !== st.gen) return stopTracks(stream);
                    st.local = stream;
                    return api(withId(U.accept, id), 'POST').then(function () {
                        if (g !== st.gen) return;
                        return buildPc(g).then(function () { if (g === st.gen) { pollCall(); watchCall(); } });
                    });
                }).catch(function (e) {
                    if (g !== st.gen) return;
                    hangup();
                    alert(e.message || 'Tidak bisa menerima panggilan.');
                });
            }

            function decline() {
                ring(false);
                var id = st.call && st.call.id;
                if (id) api(withId(U.decline, id), 'POST').catch(function () {});
                cleanup();
            }

            function hangup() {
                var id = st.call && st.call.id;
                if (id) endRemote(id);
                cleanup();
            }

            function toggleMute() {
                st.muted = !st.muted;
                if (st.local) st.local.getAudioTracks().forEach(function (t) { t.enabled = !st.muted; });
                render();
            }

            function cleanup() {
                st.gen++; // batalkan semua langkah async yang masih berjalan
                clearTimeout(st.pollT); clearInterval(st.tickT); ring(false);
                if (st.pc) { try { st.pc.close(); } catch (e) {} }
                stopTracks(st.local);
                var a = $('crm-call-audio'); if (a) a.srcObject = null;
                st.pc = null; st.local = null; st.call = null; st.role = null; st.queue = []; st.ice = []; st.muted = false; st.phase = 'idle';
                render();
            }

            window.addEventListener('beforeunload', function (e) {
                if (['calling', 'connecting', 'connected'].indexOf(st.phase) >= 0) { e.preventDefault(); e.returnValue = ''; }
            });
            window.addEventListener('pagehide', function () {
                if (st.call && ['calling', 'connecting', 'connected'].indexOf(st.phase) >= 0) {
                    var fd = new FormData(); fd.append('_token', csrf);
                    navigator.sendBeacon(withId(U.end, st.call.id), fd);
                }
            });

            window.addEventListener('crm-rt', function (e) {
                var d = e.detail || {}, k = d.kind;
                if (k === 'call' && d.status) {
                    var same = st.call && st.call.id === d.call;
                    if (d.status === 'ringing' && st.phase === 'idle') { // langsung berdering tanpa menunggu server
                        st.phase = 'ringing-in'; st.call = { id: d.call }; st.name = d.caller_name || 'Rekan'; st.role = 'callee';
                        render(); ring(true); return;
                    }
                    if (same && ['ringing', 'accepted'].indexOf(d.status) < 0) {
                        var declined = st.phase === 'calling' && d.status === 'declined';
                        cleanup();
                        if (declined) alert('Panggilan ditolak.');
                        return;
                    }
                    if (same && d.status === 'accepted' && st.phase === 'calling') { st.phase = 'connecting'; render(); }
                }
                if (k === 'call' || k === 'signal') { pollIdle(); pollCall(); }
            });
            window.addEventListener('crm-rt-up', pollIdle);
            // Tanpa WebSocket: cek berkala. Dengan WebSocket: hanya saat berdering (mendeteksi batas waktu).
            (function idleLoop() {
                st.idleT = setTimeout(function () {
                    if (!window.CRM_RT || st.phase === 'ringing-in') pollIdle();
                    idleLoop();
                }, window.CRM_RT ? 5000 : 4000);
            })();
            setTimeout(pollIdle, 1500);
            window.crmCall = { start: start, accept: accept, decline: decline, hangup: hangup, toggleMute: toggleMute };
        })();
    </script>
@endif
@endauth
