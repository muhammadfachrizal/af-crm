<div class="crm-content" wire:poll.{{ \VentureDrake\LaravelCrm\Support\Realtime::enabled() ? '20s' : '4s' }} x-data x-on:crm-rt.window="$wire.$refresh()" x-on:team-chat-scroll.window="$nextTick(() => { const b = document.getElementById('team-chat-scroll'); if (b) b.scrollTop = b.scrollHeight; })">
    <style>
        #team-chat-box { height: calc(100vh - 11rem); min-height: 28rem; }
        @media (max-width: 1023px) { #team-chat-box { height: calc(100vh - 9rem); } }
    </style>

    <x-mary-header title="Chat Tim" subtitle="Pesan dan panggilan suara antar pengguna" separator progress-indicator>
        <x-slot:actions>
            <x-mary-button label="Chat pelanggan" icon="fas.comments" link="{{ url(route('laravel-crm.chat.index')) }}" class="btn-sm btn-outline" />
            <x-mary-button label="Baru" icon="o-plus" class="btn-sm btn-primary text-white" wire:click="openNew('direct')" />
        </x-slot:actions>
    </x-mary-header>

    <div id="team-chat-box" class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- ============ DAFTAR PERCAKAPAN ============ --}}
        <div class="{{ $current ? 'hidden lg:flex' : 'flex' }} flex-col lg:col-span-1 card bg-base-100 border border-base-300 overflow-hidden">
            <div class="p-3 border-b border-base-300">
                <x-mary-input placeholder="Cari percakapan..." wire:model.live.debounce.300ms="search" icon="o-magnifying-glass" clearable />
            </div>
            <div class="flex-1 overflow-y-auto">
                @forelse($threads as $t)
                    <button type="button" wire:click="select('{{ $t['id'] }}')" wire:key="thread-{{ $t['id'] }}"
                            class="w-full text-left px-4 py-3 flex gap-3 items-center border-b border-base-200 hover:bg-base-200 {{ $threadId === $t['id'] ? 'bg-base-200' : '' }}">
                        <div class="w-11 h-11 rounded-full bg-primary/15 text-primary flex items-center justify-center font-bold shrink-0">
                            @if($t['type'] === 'group') <x-mary-icon name="o-user-group" class="w-5 h-5" /> @else {{ mb_strtoupper(mb_substr($t['name'], 0, 1)) }} @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex justify-between gap-2">
                                <span class="font-semibold truncate {{ $t['unread'] ? '' : 'font-medium' }}">{{ $t['name'] }}</span>
                                <span class="text-xs opacity-60 shrink-0">@if($t['last_at'])<time data-iso="{{ $t['last_at'] }}" data-f="d">{{ \VentureDrake\LaravelCrm\Support\LocalTime::fmt($t['last_at'], \Illuminate\Support\Carbon::parse($t['last_at'])->isToday() ? 'H:i' : 'd M') }}</time>@endif</span>
                            </div>
                            <div class="flex justify-between gap-2">
                                <span class="text-sm opacity-70 truncate">@if($t['last_message']){{ $t['last_message']['mine'] ? 'Kamu: ' : '' }}{{ $t['last_message']['body'] }}@else Belum ada pesan @endif</span>
                                @if($t['unread'] > 0)<span class="badge badge-primary badge-sm text-white shrink-0">{{ $t['unread'] > 99 ? '99+' : $t['unread'] }}</span>@endif
                            </div>
                        </div>
                    </button>
                @empty
                    <div class="p-6 text-sm opacity-60 text-center">Belum ada percakapan.<br>Klik "Baru" untuk mulai chat dengan rekan.</div>
                @endforelse
            </div>
        </div>

        {{-- ============ ISI PERCAKAPAN ============ --}}
        <div class="{{ $current ? 'flex' : 'hidden lg:flex' }} flex-col lg:col-span-2 card bg-base-100 border border-base-300 overflow-hidden">
            @if($current)
                <div class="px-4 py-3 border-b border-base-300 flex items-center gap-3">
                    <button type="button" class="btn btn-ghost btn-sm btn-square lg:hidden" wire:click="select(null)"><x-mary-icon name="o-arrow-left" class="w-5 h-5" /></button>
                    <div class="w-10 h-10 rounded-full bg-primary/15 text-primary flex items-center justify-center font-bold shrink-0">
                        @if($current['type'] === 'group') <x-mary-icon name="o-user-group" class="w-5 h-5" /> @else {{ mb_strtoupper(mb_substr($current['name'], 0, 1)) }} @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold truncate">{{ $current['name'] }}</div>
                        @if($current['type'] === 'group')<div class="text-xs opacity-60 truncate">{{ collect($current['members'])->pluck('name')->implode(', ') }}</div>@endif
                    </div>
                    @if($current['type'] === 'direct' && $current['other_user_id'])
                        <button type="button" class="btn btn-ghost btn-sm btn-square" title="Telepon (suara)"
                                onclick="window.crmCall && window.crmCall.start({{ $current['other_user_id'] }}, @js($current['name']))">
                            <x-mary-icon name="o-phone" class="w-5 h-5" />
                        </button>
                    @else
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="openNew('add')">Tambah anggota</button>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="leave" wire:confirm="Keluar dari grup ini?">Keluar</button>
                    @endif
                </div>

                <div id="team-chat-scroll" class="flex-1 overflow-y-auto p-4 grid gap-2 content-start bg-base-200/40"
                     x-data x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
                     x-effect="$nextTick(() => { if ($el.scrollHeight - $el.scrollTop - $el.clientHeight < 160) $el.scrollTop = $el.scrollHeight })">
                    @if(count($messages) >= $limit)
                        <button type="button" class="btn btn-ghost btn-xs justify-self-center" wire:click="loadOlder">Muat pesan sebelumnya</button>
                    @endif
                    @forelse($messages as $m)
                        @if($m['type'] === 'system' || $m['type'] === 'call')
                            <div class="text-center text-xs opacity-70 my-1" wire:key="m-{{ $m['id'] }}">
                                @if($m['type'] === 'call')<x-mary-icon name="o-phone" class="w-3 h-3 inline" /> @endif{{ $m['body'] }}
                                <span class="opacity-60">· <time data-iso="{{ $m['at'] }}" data-f="t">{{ \VentureDrake\LaravelCrm\Support\LocalTime::fmt($m['at']) }}</time></span>
                            </div>
                        @else
                            <div class="flex {{ $m['mine'] ? 'justify-end' : 'justify-start' }}" wire:key="m-{{ $m['id'] }}">
                                <div class="max-w-[80%] rounded-2xl px-3 py-2 {{ $m['mine'] ? 'bg-primary text-white rounded-br-sm' : 'bg-base-100 border border-base-300 rounded-bl-sm' }}">
                                    @if(! $m['mine'] && $current['type'] === 'group')<div class="text-xs font-semibold opacity-70 mb-0.5">{{ $m['user_name'] }}</div>@endif
                                    @if(! empty($m['attachment']))
                                        @php($att = $m['attachment'])
                                        @php($attUrl = url(route('laravel-crm.tc.team-chat.file', $att['id'])))
                                        @if($att['is_image'])
                                            <a href="{{ $attUrl }}" target="_blank" class="block mb-1"><img src="{{ $attUrl }}" alt="{{ $att['name'] }}" loading="lazy" class="rounded-lg max-h-64 object-cover"></a>
                                        @else
                                            <a href="{{ $attUrl }}" class="flex items-center gap-2 mb-1 underline-offset-2 hover:underline">
                                                <x-mary-icon name="o-document" class="w-5 h-5 shrink-0" />
                                                <span class="truncate text-sm">{{ $att['name'] }}</span>
                                                <span class="text-xs opacity-70 shrink-0">{{ $att['size'] >= 1048576 ? round($att['size'] / 1048576, 1).' MB' : max(1, round($att['size'] / 1024)).' KB' }}</span>
                                            </a>
                                        @endif
                                    @endif
                                    @if($m['body'] !== '')<div class="whitespace-pre-wrap break-words text-sm">{{ $m['body'] }}</div>@endif
                                    <div class="text-[10px] opacity-70 text-right mt-0.5">
                                        <time data-iso="{{ $m['at'] }}" data-f="t">{{ \VentureDrake\LaravelCrm\Support\LocalTime::fmt($m['at']) }}</time>
                                        @if($m['mine'])<span class="{{ $m['read'] ? 'text-sky-200' : '' }}">{{ $m['read'] ? '✓✓' : '✓' }}</span>@endif
                                    </div>
                                </div>
                            </div>
                        @endif
                    @empty
                        <div class="text-center text-sm opacity-60 py-10">Belum ada pesan. Sapa dulu!</div>
                    @endforelse
                </div>

                <form wire:submit="send" class="p-3 border-t border-base-300 flex gap-2 items-end">
                    <label class="btn btn-ghost btn-square cursor-pointer" title="Lampirkan gambar / berkas (maks. 10 MB)">
                        <x-mary-icon name="o-paper-clip" class="w-5 h-5" />
                        <input type="file" class="hidden" wire:model="upload">
                    </label>
                    <textarea wire:model="body" rows="1" placeholder="Tulis pesan..." class="textarea textarea-bordered flex-1 min-h-0"
                              x-data x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.send(); }"></textarea>
                    <x-mary-button type="submit" icon="o-paper-airplane" class="btn-primary text-white btn-square" spinner="send" />
                </form>
                <div wire:loading wire:target="upload" class="px-4 pb-2 text-xs opacity-70">Mengunggah berkas…</div>
            @else
                <div class="flex-1 flex flex-col items-center justify-center text-center p-8 opacity-70">
                    <x-mary-icon name="o-chat-bubble-left-right" class="w-14 h-14 mb-3" />
                    <div class="font-semibold">Pilih percakapan atau mulai yang baru</div>
                    <div class="text-sm">Chat dengan rekan, buat grup, atau telepon langsung dari sini.</div>
                </div>
            @endif
        </div>
    </div>

    {{-- ============ PERCAKAPAN BARU ============ --}}
    <x-mary-drawer wire:model="showNew" :title="$newMode === 'add' ? 'Tambah anggota' : 'Percakapan baru'" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
        <div class="flex gap-2 mb-3 {{ $newMode === 'add' ? 'hidden' : '' }}">
            <button type="button" wire:click="openNew('direct')" class="btn btn-sm {{ $newMode === 'direct' ? 'btn-primary text-white' : 'btn-ghost border border-base-300' }}">Chat langsung</button>
            <button type="button" wire:click="openNew('group')" class="btn btn-sm {{ $newMode === 'group' ? 'btn-primary text-white' : 'btn-ghost border border-base-300' }}">Grup baru</button>
        </div>
        @if($newMode === 'group')
            <x-mary-input label="Nama grup" wire:model="groupName" class="mb-3" />
        @endif
        <x-mary-input placeholder="Cari nama..." wire:model.live.debounce.250ms="userSearch" icon="o-magnifying-glass" clearable class="mb-3" />
        <div class="grid gap-1">
            @foreach($newMode === 'add' && $current ? $people->whereNotIn('id', collect($current['members'])->pluck('id')) : $people as $u)
                @if($newMode === 'direct')
                    <button type="button" wire:click="startDirect({{ $u->id }})" wire:key="p-{{ $u->id }}" class="flex items-center gap-3 p-2 rounded-lg hover:bg-base-200 text-left">
                        <div class="w-9 h-9 rounded-full bg-primary/15 text-primary flex items-center justify-center font-bold">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                        <div><div class="text-sm font-medium">{{ $u->name }}</div><div class="text-xs opacity-60">{{ $u->email }}</div></div>
                    </button>
                @else
                    <label class="flex items-center gap-3 p-2 rounded-lg hover:bg-base-200 cursor-pointer" wire:key="p-{{ $u->id }}">
                        <input type="checkbox" class="checkbox checkbox-sm" value="{{ $u->id }}" wire:model="selected">
                        <div class="w-9 h-9 rounded-full bg-primary/15 text-primary flex items-center justify-center font-bold">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                        <div class="text-sm font-medium">{{ $u->name }}</div>
                    </label>
                @endif
            @endforeach
            @if($people->isEmpty())<div class="text-sm opacity-60 p-2">Tidak ada pengguna.</div>@endif
        </div>
        @if($newMode === 'add')
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showNew = false" />
                <x-mary-button label="Tambahkan" class="btn-primary text-white" wire:click="addMembers" spinner="addMembers" />
            </x-slot:actions>
        @elseif($newMode === 'group')
            @error('selected') <div class="text-error text-xs mt-2">{{ $message }}</div> @enderror
            @error('groupName') <div class="text-error text-xs mt-2">{{ $message }}</div> @enderror
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showNew = false" />
                <x-mary-button label="Buat grup" class="btn-primary text-white" wire:click="createGroup" spinner="createGroup" />
            </x-slot:actions>
        @endif
    </x-mary-drawer>

    <script>
        (function () {
            if (window.__crmLocalTime) return;
            window.__crmLocalTime = true;

            function fmt() {
                document.querySelectorAll('time[data-iso]').forEach(function (el) {
                    var d = new Date(el.dataset.iso);
                    if (isNaN(d)) return;
                    var hm = d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
                    var out = hm;
                    if (el.dataset.f === 'd' && d.toDateString() !== new Date().toDateString()) {
                        out = d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
                    }
                    if (el.textContent !== out) el.textContent = out;
                });
            }
            new MutationObserver(fmt).observe(document.body, { childList: true, subtree: true });
            document.addEventListener('DOMContentLoaded', fmt);
            fmt();
        })();
    </script>
</div>
