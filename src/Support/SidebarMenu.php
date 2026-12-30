<?php

namespace VentureDrake\LaravelCrm\Support;

use VentureDrake\LaravelCrm\Services\TeamChatService;

/** Satu-satunya daftar menu sidebar: dipakai untuk tampilan menu DAN pencarian menu. */
class SidebarMenu
{
    public static function groups(): array
    {
        $user = auth()->user();
        $can = fn (string ...$p) => collect($p)->contains(fn ($x) => $user->can($x));
        $modules = config('laravel-crm.modules');
        $on = fn (string $m) => ! $modules || (is_array($modules) && in_array($m, $modules));

        // [judul, ikon, nama route, tampil?, badge]
        $item = fn (string $title, string $icon, string $route, bool $show = true, $badge = null) => compact('title', 'icon', 'route', 'show', 'badge');
        $lang = fn (string $key) => ucwords(__('laravel-crm::lang.'.$key));

        $groups = [
            ['Super Admin', 'fas.user-shield', [
                $item('Dashboard Tenant', 'fas.chart-line', 'tenants.dashboard', CurrentTenant::isSuperAdmin()),
                $item('Tenant', 'fas.building', 'tenants.index', CurrentTenant::isSuperAdmin()),
                $item('Daftar Demo', 'fas.user-clock', 'demo-list.index', CurrentTenant::isSuperAdmin()),
                $item('Pengajuan Demo', 'fas.calendar-check', 'demo-requests.index', CurrentTenant::isSuperAdmin()),
            ]],
            ['Penjualan', 'fas.chart-line', [
                $item('Leads', 'fas.crosshairs', 'leads.index', $on('leads') && $can('view crm leads')),
                $item('Deals', 'fas.handshake', 'deals.index', $on('deals') && $can('view crm deals')),
                $item('Penawaran', 'fas.file-lines', 'quotes.index', $on('quotes') && $can('view crm quotes')),
                $item('Persetujuan', 'fas.check-double', 'approvals.index'),
            ]],
            ['Transaksi', 'fas.receipt', [
                $item('Order', 'fas.shopping-cart', 'orders.index', $on('orders') && $can('view crm orders')),
                $item('Invoice', 'fas.file-invoice', 'invoices.index', $on('invoices') && $can('view crm invoices')),
                $item('Piutang', 'fas.hand-holding-usd', 'receivables.index', $on('invoices') && $can('view crm invoices')),
                $item('Pengiriman', 'fas.shipping-fast', 'deliveries.index', $on('deliveries') && $can('view crm deliveries')),
                $item('Purchase Order', 'fas.file-invoice-dollar', 'purchase-orders.index', $on('purchase-orders') && $can('view crm purchase orders')),
            ]],
            ['Kontak & Produk', 'fas.address-book', [
                $item('Orang', 'fas.user-circle', 'people.index', $can('view crm people')),
                $item('Organisasi', 'fas.building', 'organizations.index', $can('view crm organizations')),
                $item('Produk', 'fas.tag', 'products.index', $can('view crm products')),
            ]],
            ['Komunikasi', 'fas.comments', [
                $item('Chat Tim', 'fas.user-group', 'team-chat.index', true, app(TeamChatService::class)->unreadTotal((int) $user->id) ?: null),
                $item('Chat Pelanggan', 'fas.comments', 'chat.index', $on('chat') && $can('view crm chat'), $on('chat') ? (ChatUnread::count() ?: null) : null),
                $item('Email Campaign', 'fas.envelope', 'email-campaigns.index', $on('email-marketing') && $can('view crm email-campaigns')),
                $item('SMS Campaign', 'fas.sms', 'sms-campaigns.index', $on('sms-marketing') && $can('view crm sms-campaigns')),
            ]],
            ['Aktivitas Lapangan', 'fas.briefcase', [
                $item('Tugas', 'fas.tasks', 'tasks.index', $can('view crm tasks')),
                $item('Kunjungan', 'fas.map-marker-alt', 'visits.index', $can('view crm visits')),
                $item('Aktivitas', 'fas.timeline', 'activities.index', $can('view crm activities', 'view crm tasks', 'view crm notes')),
            ]],
            ['Absensi', 'fas.fingerprint', [
                $item('Data Absensi', 'fas.fingerprint', 'attendances.index', $can('view crm attendances')),
                $item('Rekap Absensi', 'fas.table-list', 'attendance-recap.index', $can('view crm attendances')),
                $item('Shift Kerja', 'fas.business-time', 'shifts.index', $can('view crm attendances')),
                $item('Lokasi Kerja', 'fas.location-dot', 'work-locations.index', $can('view crm attendances')),
                $item('Libur & Cuti', 'fas.calendar-xmark', 'holidays.index', $can('view crm attendances')),
                $item('Kirim Notifikasi', 'fas.bell', 'push-notifications.index', $can('view crm attendances') && $can('edit crm settings')),
            ]],
            ['Laporan & Kinerja', 'fas.chart-pie', [
                $item('Laporan', 'fas.chart-pie', 'reports.index', $can('view crm deals')),
                $item('Komisi & Performa', 'fas.trophy', 'commissions.index'),
            ]],
            ['Master Data', 'fas.database', [
                $item($lang('pipelines'), 'fas.filter', 'pipelines.index', $can('view crm pipelines')),
                $item($lang('pipeline_stages'), 'fas.stairs', 'pipeline-stages.index', $can('view crm pipelines')),
                $item($lang('lead_sources'), 'fas.bullseye', 'lead-sources.index', $can('view crm lead sources')),
                $item($lang('product_categories'), 'fas.boxes', 'product-categories.index', $can('view crm product categories')),
                $item($lang('tax_rates'), 'fas.percent', 'tax-rates.index', $can('view crm tax rates')),
                $item($lang('labels'), 'fas.tags', 'labels.index', $can('view crm labels')),
                $item($lang('custom_fields'), 'fas.pen-to-square', 'fields.index', $can('view crm fields')),
                $item($lang('custom_field_groups'), 'fas.layer-group', 'field-groups.index', $can('view crm fields')),
            ]],
            ['Pengaturan', 'fas.cog', [
                $item('Umum', 'fas.sliders', 'settings.edit', $can('view crm settings')),
                $item('Pengguna', 'fas.user', 'users.index', $can('view crm users')),
                $item('Tim', 'fas.users', 'teams.index', $on('teams') && $can('view crm teams')),
                $item('Peran & Izin', 'fas.key', 'roles.index', $can('view crm roles')),
                $item('Chat Widget & WhatsApp', 'fas.comment-dots', 'chat-widgets.index', $on('chat') && $can('manage crm chat widgets')),
                $item('Integrasi', 'fas.plug', 'integrations', $can('view crm integrations')),
                $item('Otomasi', 'fas.robot', 'automation.index', $can('view crm settings')),
                $item('Audit Log', 'fas.clipboard-list', 'audit-log.index', $can('view crm settings')),
                $item($lang('features'), 'fas.lightbulb', 'features.index', $on('features') && $can('view crm features')),
                $item($lang('monitors'), 'fas.heartbeat', 'monitors.index', $on('monitoring') && $can('view crm monitors')),
            ]],
        ];

        $result = [];

        foreach ($groups as [$title, $icon, $items]) {
            $items = collect($items)->where('show', true)->filter(fn ($i) => TenantModules::enabled(TenantModules::moduleFor($i['route'])))
                ->map(fn ($i) => ['url' => url(route('laravel-crm.'.$i['route']))] + $i)
                ->values()->all();

            if ($items) {
                $result[] = compact('title', 'icon', 'items');
            }
        }

        return $result;
    }
}
