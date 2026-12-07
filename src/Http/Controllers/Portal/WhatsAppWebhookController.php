<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Portal;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use VentureDrake\LaravelCrm\Models\ChatWidget;
use VentureDrake\LaravelCrm\Services\WhatsAppService;
use VentureDrake\LaravelCrm\Support\CurrentTenant;

/**
 * Webhook WhatsApp Cloud API (PUBLIK, di luar middleware web: tanpa sesi/CSRF).
 *
 *   GET  /p/whatsapp/webhook  -> verifikasi langganan dari Meta (hub.verify_token / hub.challenge)
 *   POST /p/whatsapp/webhook  -> pesan masuk & status pengiriman (ditandatangani X-Hub-Signature-256)
 *
 * Meta mengirim ulang kalau balasan bukan 2xx, jadi pesan yang valid selalu dijawab 200 secepatnya.
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        // PHP mengubah titik pada nama parameter query menjadi underscore (hub.mode -> hub_mode).
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));

        if ($mode === 'subscribe' && $token !== '') {
            $widgets = CurrentTenant::withoutTenancy(
                fn () => ChatWidget::withoutGlobalScopes()->where('channel', 'whatsapp')->get()
            );

            foreach ($widgets as $widget) {
                $expected = (string) $widget->setting('verify_token', '');

                if ($expected !== '' && hash_equals($expected, $token)) {
                    return response($challenge, 200)->header('Content-Type', 'text/plain');
                }
            }
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, WhatsAppService $whatsapp): Response
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload) || ($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return response('Ignored', 200);
        }

        // Tanda tangan diperiksa per nomor (tiap widget punya app secret sendiri).
        $verified = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

                if (! $phoneNumberId) {
                    continue;
                }

                $widget = CurrentTenant::withoutTenancy(
                    fn () => ChatWidget::withoutGlobalScopes()
                        ->where('channel', 'whatsapp')
                        ->where('wa_phone_number_id', $phoneNumberId)
                        ->where('is_active', true)
                        ->first()
                );

                if (! $widget) {
                    continue;
                }

                if (! isset($verified[$widget->id])) {
                    $verified[$widget->id] = $whatsapp->validSignature($request, $widget);
                }

                if (! $verified[$widget->id]) {
                    Log::warning('[laravel-crm] WhatsApp webhook: signature tidak valid untuk widget '.$widget->id);

                    return response('Invalid signature', 403);
                }

                try {
                    CurrentTenant::runAs($widget->tenant_id, fn () => $whatsapp->handleValue($widget, $value));
                } catch (\Throwable $e) {
                    // Jangan sampai Meta mengulang tanpa henti karena satu pesan bermasalah.
                    Log::error('[laravel-crm] WhatsApp webhook error: '.$e->getMessage());
                }
            }
        }

        return response('EVENT_RECEIVED', 200);
    }
}
