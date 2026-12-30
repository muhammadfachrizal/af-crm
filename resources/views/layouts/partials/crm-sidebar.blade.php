@php
    $groups = \VentureDrake\LaravelCrm\Support\SidebarMenu::groups();
    $dashboardUrl = url(route('laravel-crm.dashboard'));
    $searchIndex = collect([['title' => 'Dashboard', 'group' => '', 'url' => $dashboardUrl]])
        ->concat(collect($groups)->flatMap(fn ($g) => collect($g['items'])->map(fn ($i) => ['title' => $i['title'], 'group' => $g['title'], 'url' => $i['url']])))
        ->values();
@endphp

<div x-data="{
        search: '',
        menus: @js($searchIndex),
        get results() {
            const q = this.search.trim().toLowerCase();
            return q ? this.menus.filter(m => (m.title + ' ' + m.group).toLowerCase().includes(q)) : [];
        }
    }">

    <div class="px-4 pt-3 flex items-center gap-3">
        <div class="w-10 h-10 rounded-full bg-primary text-white flex items-center justify-center font-bold shrink-0">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</div>
        <div style="min-width:0">
            <div class="font-semibold truncate">{{ \VentureDrake\LaravelCrm\Models\Tenant::find(\VentureDrake\LaravelCrm\Support\CurrentTenant::id())?->name ?? config('app.name') }}</div>
            <div class="text-xs opacity-60 truncate">{{ auth()->user()->name }}</div>
        </div>
    </div>

    <div class="px-3 pt-3 pb-2">
        <input type="search" x-model="search" placeholder="Cari menu..." class="input input-sm w-full">
    </div>

    <ul x-show="search" x-cloak class="menu w-full">
        <template x-for="m in results" :key="m.url">
            <li>
                <a :href="m.url">
                    <span x-text="m.title"></span>
                    <span class="text-xs opacity-50" x-text="m.group"></span>
                </a>
            </li>
        </template>
        <li x-show="results.length === 0" class="menu-title">Menu tidak ditemukan.</li>
    </ul>

    <div x-show="!search">
        <x-mary-menu activate-by-route class="w-full">
            <x-mary-menu-item title="Dashboard" icon="fas.gauge" link="{{ $dashboardUrl }}" />

            @foreach($groups as $group)
                <x-mary-menu-sub :title="$group['title']" :icon="$group['icon']">
                    @foreach($group['items'] as $item)
                        <x-mary-menu-item :title="$item['title']" :icon="$item['icon']" :link="$item['url']"
                                          :badge="$item['badge']" badge-classes="badge-error text-white" />
                    @endforeach
                </x-mary-menu-sub>
            @endforeach
        </x-mary-menu>
    </div>
</div>
