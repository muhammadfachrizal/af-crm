<div x-data x-init="setInterval(() => { if (!window.CRM_RT && !document.hidden) $wire.$refresh() }, 15000)" x-on:crm-rt.window="if ($event.detail.kind !== 'signal') $wire.$refresh()" x-on:crm-rt-up.window="$wire.$refresh()">
    @if($visible)
        <a href="{{ url(route('laravel-crm.team-chat.index')) }}"
           class="btn btn-circle btn-primary text-white shadow-xl fixed z-30 w-14 h-14 print:hidden"
           style="right: 1.25rem; bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px));"
           title="Chat" aria-label="Chat">
            <x-mary-icon name="fas.comments" class="w-6 h-6" />
            @if($count > 0)
                <span class="badge badge-error badge-sm text-white absolute" style="top: -4px; right: -4px;">{{ $count > 99 ? '99+' : $count }}</span>
            @endif
        </a>
    @endif
</div>
