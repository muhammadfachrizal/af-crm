<div style="display:contents" x-data x-init="setInterval(() => { if (!window.CRM_RT && !document.hidden) $wire.$refresh() }, 5000)" x-on:crm-rt.window="if ($event.detail.kind !== 'signal') $wire.$refresh()" x-on:crm-rt-up.window="$wire.$refresh()">
    @php($visitor = $conversation->visitor?->fresh())
    @php($online = $visitor?->isOnline() ?? false)
    <div class="crm-wa-head">
        <a href="{{ url(route('laravel-crm.chat.index')) }}" class="btn btn-ghost btn-sm btn-square crm-wa-back">&larr;</a>
        <div class="min-w-0 flex-1">
            <div class="font-semibold truncate">{{ $visitor?->displayName() }}</div>
            <div class="text-xs opacity-60 truncate">{{ $online ? 'online' : ($visitor?->last_seen_at?->diffForHumans() ?? 'offline') }} · {{ $conversation->chat_id }}@if($visitor?->phone) · +{{ ltrim($visitor->phone, '+') }}@endif</div>
        </div>
        @if($visitor?->phone)<a href="tel:+{{ ltrim($visitor->phone, '+') }}" class="btn btn-ghost btn-sm btn-square" title="Telepon"><x-mary-icon name="o-phone" class="w-5 h-5" /></a>@endif
        @if($conversation->lead_id)
            <a href="{{ url(route('laravel-crm.leads.show', $conversation->lead)) }}" class="btn btn-sm">Lihat lead</a>
        @else
            @can('create', \VentureDrake\LaravelCrm\Models\Lead::class)
                <button type="button" class="btn btn-sm" wire:click="convertToLead" wire:confirm="Jadikan lead?">Jadikan lead</button>
            @endcan
        @endif
        @if($conversation->status !== 'closed')
            <button type="button" class="btn btn-sm" wire:click="close" wire:confirm="Tutup percakapan ini?">Tutup</button>
        @endif
    </div>

    <details class="border-b border-base-300 px-3 py-1" wire:ignore.self>
        <summary class="cursor-pointer text-xs opacity-70">Info pengunjung &amp; riwayat halaman</summary>
        <div class="grid gap-3 py-2" style="max-height:14rem;overflow-y:auto">
        {{-- RIGHT: visitor info + page-view history (1/3) --}}
        <div class="flex flex-col gap-4">
            <x-mary-card title="{{ ucfirst(__('laravel-crm::lang.visitor')) }}" shadow>
                <dl class="text-sm grid grid-cols-3 gap-y-2">
                    <dt class="opacity-60">{{ ucfirst(__('laravel-crm::lang.name')) }}</dt>
                    <dd class="col-span-2">{{ $visitor?->name ?: '—' }}</dd>

                    <dt class="opacity-60">{{ ucfirst(__('laravel-crm::lang.email')) }}</dt>
                    <dd class="col-span-2">{{ $visitor?->email ?: '—' }}</dd>

                    <dt class="opacity-60">IP</dt>
                    <dd class="col-span-2 font-mono text-xs">{{ $visitor?->ip_address ?: '—' }}</dd>

                    <dt class="opacity-60">{{ ucfirst(__('laravel-crm::lang.last_active')) }}</dt>
                    <dd class="col-span-2">{{ $visitor?->last_seen_at?->diffForHumans() ?: '—' }}</dd>

                    @if($conversation->lead_id)
                        <dt class="opacity-60">{{ ucfirst(__('laravel-crm::lang.lead')) }}</dt>
                        <dd class="col-span-2">
                            <a href="{{ url(route('laravel-crm.leads.show', $conversation->lead)) }}" class="link link-primary text-xs font-medium">
                                {{ $conversation->lead->lead_id ?? $conversation->lead->title }}
                            </a>
                        </dd>
                    @endif
                </dl>
            </x-mary-card>

            <x-mary-card title="{{ ucfirst(__('laravel-crm::lang.page_history')) }}" shadow>
                @if($pageViews->isEmpty() && $pageViewPage === 1)
                    <div class="text-sm opacity-60 text-center py-6">{{ ucfirst(__('laravel-crm::lang.no_pages_viewed')) }}</div>
                @else
                    <ul class="divide-y divide-base-200 -mx-4">
                        @foreach($pageViews as $v)
                            <li class="px-4 py-2 text-sm">
                                <div class="font-medium truncate" title="{{ $v->title ?: '—' }}">
                                    {{ $v->title ?: '(untitled)' }}
                                </div>
                                <a href="{{ $v->url }}" target="_blank" rel="noopener noreferrer"
                                   class="link link-hover text-xs opacity-70 break-all block mt-0.5"
                                   title="{{ $v->url }}">
                                    {{ $v->url }}
                                </a>
                                <div class="text-xs opacity-50 mt-1">{{ $v->viewed_at->diffForHumans() }}</div>
                            </li>
                        @endforeach
                    </ul>

                    {{-- Pagination --}}
                    @if($pageViewTotal > 1)
                        <div class="flex items-center justify-between mt-3 text-xs">
                            <x-mary-button
                                icon="o-chevron-left"
                                class="btn-xs btn-ghost"
                                wire:click="pageViewPrev"
                                :disabled="$pageViewPage <= 1"
                            />
                            <span class="opacity-60">{{ $pageViewPage }} / {{ $pageViewTotal }}</span>
                            <x-mary-button
                                icon="o-chevron-right"
                                class="btn-xs btn-ghost"
                                wire:click="pageViewNext({{ $pageViewTotal }})"
                                :disabled="$pageViewPage >= $pageViewTotal"
                            />
                        </div>
                    @endif
                @endif
            </x-mary-card>
        </div>
        </div>
    </details>

    <div class="crm-wa-scroll bg-base-200/40 p-3 flex flex-col gap-2"
         x-data x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)"
         x-effect="$nextTick(() => { if ($el.scrollHeight - $el.scrollTop - $el.clientHeight < 200) $el.scrollTop = $el.scrollHeight })"
         x-on:chat-sent.window="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                @forelse($messages as $m)
                    @if($m->sender_type === 'system')
                        <div class="flex justify-center">
                            <div class="text-xs opacity-60 bg-base-200 rounded-full px-3 py-1 italic">
                                {{ $m->body }}
                            </div>
                        </div>
                    @else
                        <div class="flex {{ $m->isFromAgent() ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[70%] rounded-2xl px-4 py-2 {{ $m->isFromAgent() ? 'bg-primary text-white' : 'bg-base-200' }}">
                                <div class="text-xs opacity-70 mb-1">{{ $m->senderName() }} • {{ $m->created_at->diffForHumans() }}</div>
                                @if($m->media_path)
                                    @php($mediaUrl = url(route('laravel-crm.tc.chat.media', $m->id)))
                                    @if(str_starts_with((string) $m->media_mime, 'image/'))
                                        <a href="{{ $mediaUrl }}" target="_blank"><img src="{{ $mediaUrl }}" alt="{{ $m->media_name }}" loading="lazy" class="rounded-lg max-h-64 mb-1"></a>
                                    @else
                                        <a href="{{ $mediaUrl }}" class="block underline mb-1">{{ $m->media_name }}</a>
                                    @endif
                                @endif
                                <div class="whitespace-pre-wrap break-words">{{ $m->body }}</div>
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="text-center text-sm opacity-60 py-10">{{ ucfirst(__('laravel-crm::lang.no_messages_yet')) }}</div>
                @endforelse
    </div>

    @can('reply', $conversation)
        @if($conversation->status !== 'closed')
            <div class="border-t border-base-300 px-3 py-2">
                <div style="max-height:14rem;overflow-y:auto">
                    @if($quickReplies !== null)
                        <details class="mt-3 border border-base-300 rounded-lg p-2">
                            <summary class="cursor-pointer text-sm font-medium">Balasan cepat ({{ $quickReplies->count() }})</summary>
                            <div class="flex flex-wrap gap-2 mt-2">
                                @foreach($quickReplies as $q)
                                    <span class="join" wire:key="qr-{{ $q->id }}">
                                        <button type="button" class="btn btn-xs join-item" wire:click="useQuickReply({{ $q->id }})" title="{{ $q->body }}">{{ $q->title }}</button>
                                        <button type="button" class="btn btn-xs btn-ghost join-item" wire:click="deleteQuickReply({{ $q->id }})" wire:confirm="Hapus balasan cepat ini?">&times;</button>
                                    </span>
                                @endforeach
                            </div>
                            <div class="grid gap-2 mt-3">
                                <input type="text" wire:model="quickTitle" class="input input-sm w-full" placeholder="Judul, mis. Salam pembuka">
                                <textarea wire:model="quickBody" class="textarea textarea-sm w-full" rows="2" placeholder="Isi balasan"></textarea>
                                @error('quickTitle') <div class="text-error text-xs">{{ $message }}</div> @enderror
                                @error('quickBody') <div class="text-error text-xs">{{ $message }}</div> @enderror
                                <button type="button" class="btn btn-sm justify-self-end" wire:click="saveQuickReply">Simpan balasan</button>
                            </div>
                        </details>
                    @endif
                </div>
                <form wire:submit="send" class="flex gap-2 items-end mt-2">
                    <textarea wire:model="body" rows="1" class="textarea w-full" style="max-height:8rem" placeholder="Ketik pesan..."
                              x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); $wire.send() }"></textarea>
                    <button type="submit" class="btn btn-primary btn-circle text-white" wire:loading.attr="disabled" wire:target="send" title="Kirim"><x-mary-icon name="o-paper-airplane" class="w-5 h-5" /></button>
                </form>
                @error('body') <div class="text-error text-xs">{{ $message }}</div> @enderror
            </div>
        @endif
    @endcan
</div>
