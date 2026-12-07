<?php

namespace VentureDrake\LaravelCrm\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use VentureDrake\LaravelCrm\Models\ChatWidget;
use VentureDrake\LaravelCrm\Services\WhatsAppService;
use VentureDrake\LaravelCrm\Support\CurrentTenant;

/**
 * Pasang / ubah saluran WhatsApp (Cloud API Meta) tanpa lewat UI web.
 *
 *   php artisan crm:whatsapp-setup --phone-number-id=123 --token=EAAG... --app-secret=abc --name="Toko"
 *   php artisan crm:whatsapp-setup --show          # tampilkan URL webhook + verify token
 *
 * Opsi yang tidak diisi tidak mengubah nilai lama. Verify token dibuat otomatis kalau belum ada.
 */
class WhatsAppSetup extends Command
{
    protected $signature = 'crm:whatsapp-setup
        {--phone-number-id= : Phone Number ID dari dashboard Meta (bukan nomor teleponnya)}
        {--token= : Access token (token sementara 24 jam untuk uji, System User token untuk jangka panjang)}
        {--app-secret= : App Secret (Meta App > Settings > Basic), dipakai memverifikasi tanda tangan webhook}
        {--verify-token= : Verify token pilihanmu untuk webhook (otomatis kalau kosong)}
        {--graph-version= : Versi Graph API, default '.WhatsAppService::DEFAULT_GRAPH_VERSION.'}
        {--name= : Nama saluran di CRM}
        {--tenant= : ID tenant (kalau CRM multi-tenant)}
        {--disable : Nonaktifkan saluran}
        {--show : Hanya tampilkan konfigurasi}';

    protected $description = 'Atur saluran WhatsApp Cloud API untuk chat CRM';

    public function handle(): int
    {
        $tenant = $this->option('tenant') !== null ? (int) $this->option('tenant') : null;

        return CurrentTenant::runAs($tenant, fn () => $this->configureWhatsApp($tenant));
    }

    protected function configureWhatsApp(?int $tenant): int
    {
        $widget = ChatWidget::withoutGlobalScopes()
            ->where('channel', 'whatsapp')
            ->when($tenant, fn ($q) => $q->where('tenant_id', $tenant))
            ->first();

        if ($this->option('show')) {
            if (! $widget) {
                $this->warn('Belum ada saluran WhatsApp. Jalankan perintah ini dengan --phone-number-id dan --token.');

                return self::FAILURE;
            }

            $this->printConfig($widget);

            return self::SUCCESS;
        }

        $settings = $widget?->settings ?? [];
        foreach (['token' => 'access_token', 'app-secret' => 'app_secret', 'verify-token' => 'verify_token', 'graph-version' => 'graph_version'] as $opt => $key) {
            if ($this->option($opt)) {
                $settings[$key] = $this->option($opt);
            }
        }
        $settings['verify_token'] = $settings['verify_token'] ?? Str::random(32);

        $attributes = ['settings' => $settings];

        if ($this->option('phone-number-id')) {
            $attributes['wa_phone_number_id'] = $this->option('phone-number-id');
        }
        if ($this->option('name')) {
            $attributes['name'] = $this->option('name');
        }
        if ($this->option('disable')) {
            $attributes['is_active'] = false;
        } elseif ($widget) {
            $attributes['is_active'] = true;
        }

        if ($widget) {
            $widget->forceFill($attributes)->save();
        } else {
            if (empty($attributes['wa_phone_number_id'])) {
                $this->error('Saluran baru butuh --phone-number-id.');

                return self::FAILURE;
            }

            $widget = new ChatWidget;
            $widget->forceFill($attributes + [
                'external_id' => Uuid::uuid4()->toString(),
                'public_key' => Str::random(40),
                'name' => $attributes['name'] ?? 'WhatsApp',
                'channel' => 'whatsapp',
                'is_active' => true,
            ] + ($tenant ? ['tenant_id' => $tenant] : []))->save();
        }

        $this->info('Saluran WhatsApp tersimpan.');
        $this->printConfig($widget->fresh());

        foreach (['access_token' => '--token', 'app_secret' => '--app-secret'] as $key => $opt) {
            if (! $widget->fresh()->setting($key)) {
                $this->warn("Belum ada {$key}. Isi dengan {$opt}.".($key === 'app_secret' ? ' Tanpa ini webhook ditolak (tanda tangan tidak bisa diverifikasi).' : ''));
            }
        }

        return self::SUCCESS;
    }

    protected function printConfig(ChatWidget $widget): void
    {
        $this->newLine();
        $this->line('Nama            : '.$widget->name.($widget->is_active ? '' : '  (NONAKTIF)'));
        $this->line('Phone Number ID : '.$widget->wa_phone_number_id);
        $this->line('Graph version   : '.$widget->setting('graph_version', WhatsAppService::DEFAULT_GRAPH_VERSION));
        $this->line('Access token    : '.($widget->setting('access_token') ? 'terisi' : 'KOSONG'));
        $this->line('App secret      : '.($widget->setting('app_secret') ? 'terisi' : 'KOSONG'));
        $this->newLine();
        $this->line('Isi di Meta > WhatsApp > Configuration > Webhook:');
        $this->line('  Callback URL : '.url('/p/whatsapp/webhook'));
        $this->line('  Verify token : '.$widget->setting('verify_token'));
        $this->line('  Subscribe    : messages');
    }
}
