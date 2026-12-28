<div style="display:contents" x-data x-init="setInterval(() => { if (!window.CRM_RT && !document.hidden) $wire.$refresh() }, 10000)" x-on:crm-rt.window="if ($event.detail.kind !== 'signal') $wire.$refresh()" x-on:crm-rt-up.window="$wire.$refresh()">
    <div class="crm-wa-head">
        <span class="font-semibold flex-1">Chat Pelanggan</span>
        @can('reply crm chat')
            <button type="button" class="btn btn-primary btn-sm text-white" wire:click="openStart">+ Baru</button>
        @endcan
    </div>
    <div class="p-2 flex gap-2">
        <input type="search" class="input input-sm w-full" placeholder="Cari nama / nomor..." wire:model.live.debounce.300ms="search">
        <select class="select select-sm" style="width:8rem" wire:model.live="status">
            <option value="open">Terbuka</option>
            <option value="pending">Pending</option>
            <option value="closed">Ditutup</option>
            <option value="">Semua</option>
        </select>
    </div>
    <div class="crm-wa-scroll">
        @forelse($conversations as $c)
            <a href="{{ url(route('laravel-crm.chat.show', $c)) }}" class="crm-wa-row {{ $active === $c->id ? 'is-active' : '' }}" wire:key="c-{{ $c->id }}">
                <div class="w-10 h-10 rounded-full bg-primary/15 text-primary flex items-center justify-center font-bold shrink-0">{{ mb_strtoupper(mb_substr((string) $c->visitor_name, 0, 1)) }}</div>
                <div class="min-w-0 flex-1">
                    <div class="flex justify-between gap-2">
                        <span class="font-semibold truncate">{{ $c->visitor_name }}</span>
                        <span class="text-xs opacity-60 shrink-0">{{ $c->last_message_at ? \Illuminate\Support\Carbon::parse($c->last_message_at)->diffForHumans(null, true) : '' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-sm opacity-70 truncate">{{ $c->last_message_preview }}</span>
                        @if($c->unread_count > 0 && $active !== $c->id)<span class="badge badge-error badge-sm text-white shrink-0">{{ $c->unread_count > 99 ? '99+' : $c->unread_count }}</span>@endif
                    </div>
                </div>
            </a>
        @empty
            <div class="p-6 text-sm opacity-60 text-center">Belum ada percakapan.</div>
        @endforelse
        @if($conversations->hasMorePages())
            <button type="button" class="btn btn-ghost btn-sm w-full" wire:click="loadMore">Muat lagi</button>
        @endif
    </div>

    {{-- Chat baru: mulai percakapan WhatsApp lewat template --}}
    <x-mary-drawer wire:model="showStart" title="Chat baru (WhatsApp)" subtitle="Pesan pertama harus berupa template yang sudah disetujui Meta" separator with-close-button close-on-escape class="w-11/12 lg:w-1/3" right>
        <x-mary-form wire:submit="startChat">
            <div class="grid gap-3">
                <x-mary-input label="Nomor WhatsApp" wire:model="startPhone" placeholder="0812xxxxxxx atau +62812xxxxxxx" icon="o-phone" />
                <x-mary-input label="Nama (opsional)" wire:model="startName" />
                <x-mary-input label="Nama template" wire:model="startTemplate" hint="Nomor uji Meta menyediakan hello_world (bahasa en_US)." />
                <x-mary-input label="Kode bahasa template" wire:model="startLanguage" hint="Mis. id, en_US" />
                <x-mary-input label="Isi variabel template (opsional)" wire:model="startParams" hint="Pisahkan dengan koma, urut sesuai variabel 1, 2, 3 pada template" />
                <div class="text-xs opacity-60">Setelah pelanggan membalas, kamu bisa chat bebas selama 24 jam.</div>
            </div>
            <x-slot:actions>
                <x-mary-button label="Batal" @click="$wire.showStart = false" />
                <x-mary-button label="Kirim" icon="o-paper-airplane" class="btn-primary text-white" type="submit" spinner="startChat" />
            </x-slot:actions>
        </x-mary-form>
    </x-mary-drawer>
</div>
