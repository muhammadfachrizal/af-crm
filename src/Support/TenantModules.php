<?php

namespace VentureDrake\LaravelCrm\Support;

use VentureDrake\LaravelCrm\Models\Tenant;

/** Modul yang aktif per tenant. crm_tenants.modules = null berarti semua aktif. */
class TenantModules
{
    /** key => [label, awalan nama route (tanpa "laravel-crm." / "api.v2.")] */
    public const ALL = [
        'leads' => ['Leads', ['leads']],
        'deals' => ['Deals', ['deals']],
        'quotes' => ['Penawaran', ['quotes']],
        'orders' => ['Order', ['orders']],
        'invoices' => ['Invoice & Piutang', ['invoices', 'receivables']],
        'deliveries' => ['Pengiriman', ['deliveries']],
        'purchase_orders' => ['Purchase Order', ['purchase-orders']],
        'products' => ['Produk', ['products', 'product-categories']],
        'customer_chat' => ['Chat Pelanggan & WhatsApp', ['chat', 'chats', 'chat-widgets', 'tc.chat']],
        'team_chat' => ['Chat Tim & Telepon', ['team-chat', 'tc.calls', 'calls']],
        'email_marketing' => ['Email Campaign', ['email-campaigns', 'email-templates']],
        'sms_marketing' => ['SMS Campaign', ['sms-campaigns', 'sms-templates']],
        'visits' => ['Kunjungan', ['visits']],
        'activities' => ['Tugas & Aktivitas', ['tasks', 'activities']],
        'attendance' => ['Absensi', ['attendances', 'attendance', 'attendance-recap', 'shifts', 'work-locations', 'holidays', 'push-notifications']],
        'commissions' => ['Komisi & Performa', ['commissions']],
        'approvals' => ['Persetujuan', ['approvals']],
        'reports' => ['Laporan', ['reports']],
    ];

    /** Modul pemilik sebuah route, null = selalu boleh. Argumen tanpa prefix "laravel-crm.". */
    public static function moduleFor(string $route): ?string
    {
        $route = preg_replace('/^(api\.)?(v2\.)?/', '', $route);

        foreach (self::ALL as $key => [, $prefixes]) {
            foreach ($prefixes as $prefix) {
                if ($route === $prefix || str_starts_with($route, $prefix.'.')) {
                    return $key;
                }
            }
        }

        return null;
    }

    public static function enabled(?string $module): bool
    {
        if ($module === null || CurrentTenant::isSuperAdmin() || ! ($id = CurrentTenant::id())) {
            return true;
        }

        $modules = Tenant::find($id)?->modules;

        return $modules === null || in_array($module, (array) $modules, true);
    }
}
