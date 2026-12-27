<?php

namespace VentureDrake\LaravelCrm\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\ChatConversation;
use VentureDrake\LaravelCrm\Models\ChatMessage;
use VentureDrake\LaravelCrm\Models\ChatVisitor;
use VentureDrake\LaravelCrm\Models\ChatWidget;
use VentureDrake\LaravelCrm\Support\CustomerMatcher;

/**
 * Saluran WhatsApp lewat WhatsApp Business Platform (Cloud API) dari Meta.
 *
 * Satu baris ChatWidget ber-channel 'whatsapp' = satu nomor WhatsApp. Kredensial disimpan terenkripsi
 * di kolom `settings` (access_token, app_secret, verify_token, graph_version).
 * Versi ini hanya teks: pesan masuk non-teks disimpan sebagai penanda ("[Gambar]", dst).
 */
class WhatsAppService
{
    public const DEFAULT_GRAPH_VERSION = 'v23.0';

    // ------------------------------------------------------------- kirim

    /**
     * @return array{ok: bool, id: ?string, error: ?string}
     */
    public function sendText(ChatWidget $widget, string $to, string $body): array
    {
        $token = $widget->setting('access_token');

        if (! $token || ! $widget->wa_phone_number_id) {
            return ['ok' => false, 'id' => null, 'error' => 'WhatsApp belum dikonfigurasi (token / phone number id).'];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(15)
                ->acceptJson()
                ->post($this->endpoint($widget), [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => preg_replace('/\D+/', '', $to),
                    'type' => 'text',
                    'text' => ['preview_url' => false, 'body' => $body],
                ]);
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] WhatsApp send failed: '.$e->getMessage());

            return ['ok' => false, 'id' => null, 'error' => 'Tidak bisa menghubungi WhatsApp (jaringan).'];
        }

        if ($response->successful()) {
            return ['ok' => true, 'id' => $response->json('messages.0.id'), 'error' => null];
        }

        $error = (string) ($response->json('error.message') ?? ('HTTP '.$response->status()));
        Log::warning('[laravel-crm] WhatsApp send rejected: '.$error);

        return ['ok' => false, 'id' => null, 'error' => Str::limit($error, 240, '')];
    }

    /**
     * Kirim pesan TEMPLATE (satu-satunya cara memulai percakapan / membalas di luar jendela 24 jam).
     * Template harus sudah dibuat & disetujui di Meta (nomor uji Meta menyediakan "hello_world" bahasa en_US).
     *
     * @param  string[]  $params  isi variabel {{1}}, {{2}}, ... pada badan template
     * @return array{ok: bool, id: ?string, error: ?string}
     */
    public function sendTemplate(ChatWidget $widget, string $to, string $name, string $language = 'id', array $params = []): array
    {
        $token = $widget->setting('access_token');

        if (! $token || ! $widget->wa_phone_number_id) {
            return ['ok' => false, 'id' => null, 'error' => 'WhatsApp belum dikonfigurasi (token / phone number id).'];
        }

        $template = ['name' => $name, 'language' => ['code' => $language]];

        if ($params) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], array_values($params)),
            ]];
        }

        try {
            $response = Http::withToken($token)->timeout(15)->acceptJson()->post($this->endpoint($widget), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => preg_replace('/\D+/', '', $to),
                'type' => 'template',
                'template' => $template,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] WhatsApp template send failed: '.$e->getMessage());

            return ['ok' => false, 'id' => null, 'error' => 'Tidak bisa menghubungi WhatsApp (jaringan).'];
        }

        if ($response->successful()) {
            return ['ok' => true, 'id' => $response->json('messages.0.id'), 'error' => null];
        }

        $error = (string) ($response->json('error.message') ?? ('HTTP '.$response->status()));

        return ['ok' => false, 'id' => null, 'error' => Str::limit($error, 240, '')];
    }

    /** Tandai pesan pelanggan sebagai sudah dibaca (centang biru di sisi pelanggan). Gagal = diabaikan. */
    public function markRead(ChatWidget $widget, string $waMessageId): void
    {
        $token = $widget->setting('access_token');

        if (! $token || ! $widget->wa_phone_number_id) {
            return;
        }

        try {
            Http::withToken($token)->timeout(8)->post($this->endpoint($widget), [
                'messaging_product' => 'whatsapp',
                'status' => 'read',
                'message_id' => $waMessageId,
            ]);
        } catch (\Throwable $e) {
            // tidak kritis
        }
    }

    protected function endpoint(ChatWidget $widget): string
    {
        $version = $widget->setting('graph_version', self::DEFAULT_GRAPH_VERSION);

        return "https://graph.facebook.com/{$version}/{$widget->wa_phone_number_id}/messages";
    }

    // ----------------------------------------------------------- webhook

    /** Cek X-Hub-Signature-256 terhadap isi request mentah. Tanpa app_secret = tidak bisa diverifikasi (ditolak). */
    public function validSignature(Request $request, ChatWidget $widget): bool
    {
        $secret = $widget->setting('app_secret');
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if (! $secret || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), substr($header, 7));
    }

    /**
     * Proses satu blok `value` dari webhook (sudah di dalam konteks tenant milik widget).
     */
    public function handleValue(ChatWidget $widget, array $value): void
    {
        foreach ($value['statuses'] ?? [] as $status) {
            $this->applyStatus($status);
        }

        $names = [];
        foreach ($value['contacts'] ?? [] as $contact) {
            $names[$contact['wa_id'] ?? ''] = $contact['profile']['name'] ?? null;
        }

        foreach ($value['messages'] ?? [] as $incoming) {
            $this->storeIncoming($widget, $incoming, $names[$incoming['from'] ?? ''] ?? null);
        }
    }

    protected function applyStatus(array $status): void
    {
        $id = $status['id'] ?? null;
        $state = $status['status'] ?? null; // sent | delivered | read | failed

        if (! $id || ! in_array($state, ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        $message = ChatMessage::where('wa_message_id', $id)->first();

        if (! $message) {
            return;
        }

        // jangan turun level (mis. "read" lalu datang "delivered" terlambat)
        $rank = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 0];
        if ($state !== 'failed' && ($rank[$message->delivery_status] ?? 0) >= $rank[$state]) {
            return;
        }

        $message->forceFill([
            'delivery_status' => $state,
            'delivery_error' => $state === 'failed'
                ? Str::limit((string) ($status['errors'][0]['title'] ?? $status['errors'][0]['message'] ?? 'Gagal terkirim'), 240, '')
                : null,
        ])->saveQuietly();
    }

    protected function storeIncoming(ChatWidget $widget, array $incoming, ?string $profileName): void
    {
        $waId = preg_replace('/\D+/', '', (string) ($incoming['from'] ?? ''));
        $waMessageId = $incoming['id'] ?? null;

        if ($waId === '' || ! $waMessageId) {
            return;
        }

        // Meta bisa mengirim ulang webhook yang sama: jangan simpan dua kali.
        if (ChatMessage::where('wa_message_id', $waMessageId)->exists()) {
            return;
        }

        $visitor = $this->findOrCreateVisitor($widget, $waId, $profileName);
        $service = app(ChatService::class);
        $conversation = $service->openConversationForVisitor($visitor);

        $message = $service->sendVisitorMessage($conversation, $this->bodyOf($incoming));
        $message->forceFill(['wa_message_id' => $waMessageId])->saveQuietly();
        $this->storeMedia($widget, $message, $incoming);

        try {
            $service->notifyAgentsNewMessage($conversation, $message);
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] Chat push failed: '.$e->getMessage());
        }
    }

    /** Unduh gambar/dokumen/suara/video dari Meta ke disk privat. Gagal = pesan tetap tersimpan sebagai teks. */
    protected function storeMedia(ChatWidget $widget, ChatMessage $message, array $incoming): void
    {
        $type = $incoming['type'] ?? null;
        $mediaId = $incoming[$type]['id'] ?? null;
        $token = $widget->setting('access_token');

        if (! in_array($type, ['image', 'document', 'audio', 'video', 'sticker'], true) || ! $mediaId || ! $token) {
            return;
        }

        try {
            if (! \Illuminate\Support\Facades\Schema::hasColumn($message->getTable(), 'media_path')) {
                return;
            }

            $version = $widget->setting('graph_version', self::DEFAULT_GRAPH_VERSION);
            $meta = Http::withToken($token)->timeout(10)->get("https://graph.facebook.com/{$version}/{$mediaId}")->throw()->json();

            if (empty($meta['url']) || (int) ($meta['file_size'] ?? 0) > 16 * 1024 * 1024) {
                return;
            }

            $content = Http::withToken($token)->timeout(20)->get($meta['url'])->throw()->body();
            $mime = strtok((string) ($meta['mime_type'] ?? 'application/octet-stream'), ';');
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
                'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'video/mp4' => 'mp4'][$mime] ?? 'bin';
            $path = 'crm/wa-media/'.$message->chat_conversation_id.'/'.Str::uuid().'.'.$ext;

            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $content);

            $message->forceFill([
                'media_path' => $path,
                'media_mime' => $mime,
                'media_name' => Str::limit(basename((string) ($incoming[$type]['filename'] ?? $type.'.'.$ext)), 250, ''),
            ])->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] WhatsApp media download failed: '.$e->getMessage());
        }
    }

    public function findOrCreateVisitor(ChatWidget $widget, string $waId, ?string $profileName): ChatVisitor
    {
        $visitor = ChatVisitor::where('chat_widget_id', $widget->id)->where('phone', $waId)->first();

        if (! $visitor) {
            $visitor = ChatVisitor::create([
                'chat_widget_id' => $widget->id,
                'team_id' => $widget->team_id,
                'channel' => 'whatsapp',
                'visitor_token' => 'wa-'.Str::random(40),
                'phone' => $waId,
                'name' => $profileName,
            ]);
        } elseif ($profileName && ! $visitor->name) {
            $visitor->name = $profileName;
        }

        // Pelanggan yang sudah ada di CRM (nomor HP sama) dihubungkan otomatis. Tidak membuat Person baru di sini.
        if (! $visitor->person_id && ($person = CustomerMatcher::findPersonByPhone('+'.$waId))) {
            $visitor->person_id = $person->id;
        }

        $visitor->last_seen_at = now();
        $visitor->save();

        return $visitor;
    }

    protected function bodyOf(array $m): string
    {
        $type = $m['type'] ?? 'text';

        return match ($type) {
            'text' => (string) ($m['text']['body'] ?? ''),
            'image' => $this->withCaption('[Gambar]', $m['image']['caption'] ?? null),
            'video' => $this->withCaption('[Video]', $m['video']['caption'] ?? null),
            'document' => $this->withCaption('[Dokumen: '.($m['document']['filename'] ?? 'file').']', $m['document']['caption'] ?? null),
            'audio' => '[Pesan suara]',
            'sticker' => '[Stiker]',
            'location' => '[Lokasi] '.trim(($m['location']['name'] ?? '').' '.($m['location']['address'] ?? '')),
            'contacts' => '[Kontak dibagikan]',
            'button' => (string) ($m['button']['text'] ?? '[Tombol]'),
            'interactive' => (string) ($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '[Balasan interaktif]'),
            'reaction' => '[Reaksi '.($m['reaction']['emoji'] ?? '').']',
            default => '[Pesan jenis "'.$type.'" belum didukung]',
        };
    }

    protected function withCaption(string $label, ?string $caption): string
    {
        return $caption ? $label.' '.$caption : $label;
    }
}
