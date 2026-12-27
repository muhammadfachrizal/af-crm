<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\Log;
use VentureDrake\LaravelCrm\Events\CrmRealtimePing;

/**
 * Realtime lewat WebSocket protokol Pusher (Laravel Reverb atau Pusher). Aktif otomatis bila broadcasting default = reverb / pusher.
 * Kalau tidak aktif, semuanya diam-diam tidak melakukan apa pun dan klien memakai polling seperti biasa.
 */
class Realtime
{
    public static function connection(): ?string
    {
        $default = config('broadcasting.default');

        return in_array($default, ['reverb', 'pusher'], true) ? $default : null;
    }

    public static function enabled(): bool
    {
        return static::connection() !== null && (bool) config('laravel-crm.realtime.enabled', true);
    }

    /** @param  int[]  $userIds */
    public static function ping(array $userIds, string $kind, array $data = []): void
    {
        if (! static::enabled()) {
            return;
        }

        foreach (array_unique(array_map('intval', $userIds)) as $id) {
            try {
                broadcast(new CrmRealtimePing($id, $kind, $data));
            } catch (\Throwable $e) {
                Log::debug('[laravel-crm] Realtime ping gagal: '.$e->getMessage());
            }
        }
    }

    /**
     * Konfigurasi koneksi untuk klien (web & mobile). Host/port/skema bisa ditimpa lewat config('laravel-crm.realtime')
     * bila alamat WebSocket publik berbeda dari yang dipakai server (mis. di balik proxy).
     */
    public static function clientConfig(?string $requestHost = null): ?array
    {
        $conn = static::connection();

        if (! $conn || ! static::enabled()) {
            return null;
        }

        $c = (array) config("broadcasting.connections.{$conn}", []);
        $o = (array) ($c['options'] ?? []);
        $over = (array) config('laravel-crm.realtime', []);

        $host = $over['host'] ?? ($o['host'] ?? null);
        $port = $over['port'] ?? ($o['port'] ?? null);
        $scheme = $over['scheme'] ?? ($o['scheme'] ?? (! empty($o['useTLS']) ? 'https' : 'http'));
        $custom = (bool) $host;

        if ($conn === 'pusher' && ! $host) {
            $host = 'ws-'.($o['cluster'] ?? 'mt1').'.pusher.com';
            $port = $port ?? 443;
            $scheme = 'https';
        }

        // host "localhost"/0.0.0.0 hanya berarti bagi server; klien memakai alamat yang dia pakai untuk membuka CRM
        if (! $host || in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true)) {
            $host = $requestHost;
        }

        if (! $c || empty($c['key']) || ! $host) {
            return null;
        }

        return [
            'conn' => $conn,
            'key' => $c['key'],
            'host' => $host,
            'port' => (int) ($port ?: ($scheme === 'https' ? 443 : 8080)),
            'scheme' => $scheme,
            'cluster' => $o['cluster'] ?? 'mt1',
            'custom' => $custom,
        ];
    }
}
