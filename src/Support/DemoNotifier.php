<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Kabari tim internal lewat Telegram (dan email bila diisi). Gagal kirim tidak mengganggu pendaftar. */
class DemoNotifier
{
    public static function send(string $title, array $fields): void
    {
        $text = $title."\n\n".collect($fields)->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n");
        $emails = array_filter(array_map('trim', explode(',', (string) config('laravel-crm.demo.notify_email'))));
        $chats = array_filter(array_map('trim', explode(',', (string) config('laravel-crm.demo.telegram_chat_id'))));
        $token = config('laravel-crm.demo.telegram_token');

        // setelah respons dikirim, supaya pendaftar tidak menunggu
        app()->terminating(function () use ($title, $text, $emails, $chats, $token) {
            if ($emails) {
                try {
                    Mail::raw($text, fn ($m) => $m->to($emails)->subject($title));
                } catch (\Throwable $e) {
                    Log::warning('[demo] notifikasi email gagal: '.$e->getMessage());
                }
            }

            foreach ($token ? $chats : [] as $chat) {
                try {
                    $res = Http::timeout(10)->asForm()->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $chat, 'text' => $text]);

                    if (! $res->successful()) {
                        Log::warning('[demo] Telegram menolak: '.$res->status().' '.$res->json('description'));
                    }
                } catch (\Throwable $e) {
                    // pesan error bisa memuat URL berisi token, jadi jangan dicatat mentah
                    Log::warning('[demo] Telegram tidak bisa dihubungi ('.get_class($e).').');
                }
            }
        });
    }
}
