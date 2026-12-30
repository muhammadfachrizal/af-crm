<div x-data x-init="setInterval(() => { if (!window.CRM_RT && !document.hidden) $wire.$refresh() }, 15000)" x-on:crm-rt.window="if ($event.detail.kind !== 'signal') $wire.$refresh()" x-on:crm-rt-up.window="$wire.$refresh()">
    @if($visible)
        <a href="{{ url(route('laravel-crm.team-chat.index')) }}" class="btn btn-ghost btn-sm btn-square" style="position:relative" title="Chat" aria-label="Chat">
            <x-mary-icon name="o-chat-bubble-left-right" class="w-5 h-5" />
            @if($count > 0)
                <span class="badge badge-error badge-sm text-white" style="position:absolute;top:-4px;right:-6px">{{ $count > 99 ? '99+' : $count }}</span>
            @endif
        </a>
    @endif
</div>
