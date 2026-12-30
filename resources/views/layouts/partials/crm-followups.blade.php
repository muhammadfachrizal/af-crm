@php
    $me = auth()->user();
    $cards = [];

    if ($me->can('view crm tasks')) {
        $cards[] = ['Tugas saya yang terlambat', \VentureDrake\LaravelCrm\Models\Task::whereNull('completed_at')->where('due_at', '<', now())->where('user_assigned_id', $me->id)->count(), 'tasks.index', 'o-clock'];
    }
    if ($me->can('view crm invoices')) {
        $cards[] = ['Invoice lewat jatuh tempo', \VentureDrake\LaravelCrm\Models\Invoice::whereNull('fully_paid_at')->whereDate('due_date', '<', today())->count(), 'receivables.index', 'o-banknotes'];
    }
    if ($me->can('view crm chat')) {
        $cards[] = ['Chat pelanggan belum dibaca', (int) \VentureDrake\LaravelCrm\Support\ChatUnread::count(), 'chat.index', 'o-chat-bubble-left-right'];
    }
    $cards[] = ['Chat tim belum dibaca', app(\VentureDrake\LaravelCrm\Services\TeamChatService::class)->unreadTotal((int) $me->id), 'team-chat.index', 'o-user-group'];
@endphp

<div class="mb-6">
    <div class="font-semibold mb-2">Perlu ditindaklanjuti</div>
    <div class="gap-3" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(13rem,1fr))">
        @foreach($cards as [$label, $count, $route, $icon])
            <a href="{{ url(route('laravel-crm.'.$route)) }}" class="card bg-base-100 p-4 flex-row items-center gap-3">
                <x-mary-icon :name="$icon" class="w-7 h-7 {{ $count ? 'text-warning' : 'opacity-40' }}" />
                <div>
                    <div class="text-2xl font-bold">{{ $count }}</div>
                    <div class="text-xs opacity-70">{{ $label }}</div>
                </div>
            </a>
        @endforeach
    </div>
</div>
