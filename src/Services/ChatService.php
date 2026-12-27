<?php

namespace VentureDrake\LaravelCrm\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use VentureDrake\LaravelCrm\Mail\ChatRequestInitiated;
use VentureDrake\LaravelCrm\Mail\MissedChatNotification;
use VentureDrake\LaravelCrm\Models\ChatConversation;
use VentureDrake\LaravelCrm\Models\ChatMessage;
use VentureDrake\LaravelCrm\Models\ChatVisitor;
use VentureDrake\LaravelCrm\Models\ChatVisitorPageView;
use VentureDrake\LaravelCrm\Models\ChatWidget;
use VentureDrake\LaravelCrm\Models\Lead;
use VentureDrake\LaravelCrm\Models\Person;
use VentureDrake\LaravelCrm\Repositories\ChatRepository;
use VentureDrake\LaravelCrm\Support\CustomerMatcher;
use VentureDrake\LaravelCrm\Support\Notifier;

class ChatService
{
    private ChatRepository $repository;

    public function __construct(ChatRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Find or create the visitor record for a widget + visitor token.
     */
    public function findOrCreateVisitor(ChatWidget $widget, ?string $visitorToken, array $context = []): ChatVisitor
    {
        $visitor = $visitorToken
            ? ChatVisitor::where('chat_widget_id', $widget->id)->where('visitor_token', $visitorToken)->first()
            : null;

        if (! $visitor) {
            $visitor = ChatVisitor::create([
                'chat_widget_id' => $widget->id,
                'team_id' => $widget->team_id,
                'ip_address' => $context['ip'] ?? null,
                'user_agent' => $context['user_agent'] ?? null,
                'current_url' => $context['current_url'] ?? null,
            ]);
        }

        $visitor->forceFill([
            'last_seen_at' => now(),
            'current_url' => $context['current_url'] ?? $visitor->current_url,
        ])->save();

        return $visitor;
    }

    /**
     * Find the visitor's latest non-closed conversation, if any.
     *
     * Read-only — does NOT create a new conversation. Used by endpoints
     * that should only act on an already-started conversation (e.g. init/poll).
     */
    public function findOpenConversationForVisitor(ChatVisitor $visitor): ?ChatConversation
    {
        return $visitor->conversations()
            ->where('status', '!=', 'closed')
            ->latest()
            ->first();
    }

    /**
     * Get or open a conversation for the visitor. Creates one if none exists.
     *
     * Should only be called once the visitor has explicitly initiated a chat
     * (e.g. submitted the "Start chat" identity form).
     */
    public function openConversationForVisitor(ChatVisitor $visitor): ChatConversation
    {
        $conversation = $this->findOpenConversationForVisitor($visitor);

        if (! $conversation) {
            $conversation = ChatConversation::create([
                'chat_widget_id' => $visitor->chat_widget_id,
                'chat_visitor_id' => $visitor->id,
                'channel' => $visitor->channel ?: 'web',
                'team_id' => $visitor->team_id,
                'status' => 'open',
            ]);
        }

        return $conversation;
    }

    public function sendVisitorMessage(ChatConversation $conversation, string $body): ChatMessage
    {
        return ChatMessage::create([
            'chat_conversation_id' => $conversation->id,
            'team_id' => $conversation->team_id,
            'sender_type' => 'visitor',
            'sender_id' => $conversation->chat_visitor_id,
            'body' => $body,
        ]);
    }

    /**
     * @throws \DomainException kalau percakapan WhatsApp sudah lewat jendela 24 jam (butuh template Meta).
     */
    public function sendAgentMessage(ChatConversation $conversation, int $userId, string $body): ChatMessage
    {
        if (! $conversation->canReply()) {
            throw new \DomainException('Sudah lewat 24 jam sejak pesan terakhir pelanggan. WhatsApp hanya mengizinkan balasan lewat template yang disetujui Meta. Tunggu pelanggan chat lagi.');
        }

        $message = ChatMessage::create([
            'chat_conversation_id' => $conversation->id,
            'team_id' => $conversation->team_id,
            'sender_type' => 'user',
            'sender_id' => $userId,
            'body' => $body,
        ]);

        if (! $conversation->user_assigned_id) {
            $conversation->update(['user_assigned_id' => $userId]);
        }

        if ($conversation->isWhatsApp()) {
            $this->deliverWhatsApp($conversation, $message);
        }

        return $message;
    }

    /** Normalisasi nomor ke format WhatsApp (digit dengan kode negara). Tanpa kode negara dianggap Indonesia (62). */
    public function waNumber(string $phone): string
    {
        $raw = trim($phone);
        $digits = preg_replace('/\D+/', '', $raw);

        if ($digits === '') {
            throw new \DomainException('Nomor tidak valid.');
        }

        if (str_starts_with($raw, '+') || str_starts_with($digits, '62')) {
            return $digits;
        }

        return '62'.ltrim($digits, '0');
    }

    /**
     * Mulai (atau lanjutkan) percakapan WhatsApp dengan pelanggan lewat TEMPLATE. WhatsApp tidak mengizinkan pesan
     * pertama berupa teks bebas; setelah pelanggan membalas, jendela 24 jam terbuka dan agen bisa chat bebas.
     *
     * @param  string[]  $params
     * @throws \DomainException
     */
    public function startWhatsApp(ChatWidget $widget, string $phone, ?string $name, string $template, string $language, array $params, int $userId): ChatConversation
    {
        $to = $this->waNumber($phone);
        $whatsapp = app(WhatsAppService::class);

        // Kirim dulu: kalau ditolak Meta (template belum disetujui, nomor tidak valid, dst) tidak ada data yang tersisa.
        $result = $whatsapp->sendTemplate($widget, $to, $template, $language, $params);

        if (! $result['ok']) {
            throw new \DomainException($result['error'] ?: 'Gagal mengirim template WhatsApp.');
        }

        $visitor = $whatsapp->findOrCreateVisitor($widget, $to, $name ?: null);

        if ($name && ! $visitor->name) {
            $visitor->update(['name' => $name]);
        }

        $conversation = $this->openConversationForVisitor($visitor);

        $message = ChatMessage::create([
            'chat_conversation_id' => $conversation->id,
            'team_id' => $conversation->team_id,
            'sender_type' => 'user',
            'sender_id' => $userId,
            'body' => '[Template: '.$template.']'.($params ? ' '.implode(' · ', $params) : ''),
        ]);

        $message->forceFill(['wa_message_id' => $result['id'], 'delivery_status' => 'sent'])->saveQuietly();

        if (! $conversation->user_assigned_id) {
            $conversation->update(['user_assigned_id' => $userId]);
        }

        return $conversation;
    }

    protected function deliverWhatsApp(ChatConversation $conversation, ChatMessage $message): void
    {
        $widget = $conversation->widget;
        $to = $conversation->visitor?->phone;

        if (! $widget || ! $to) {
            $message->forceFill(['delivery_status' => 'failed', 'delivery_error' => 'Nomor tujuan tidak ada.'])->saveQuietly();

            return;
        }

        $result = app(WhatsAppService::class)->sendText($widget, $to, $message->body);

        $message->forceFill([
            'wa_message_id' => $result['id'],
            'delivery_status' => $result['ok'] ? 'sent' : 'failed',
            'delivery_error' => $result['error'],
        ])->saveQuietly();
    }

    /**
     * Push + kotak notifikasi ke agen saat pesan pelanggan masuk: ke agen yang menangani percakapan,
     * atau ke semua user ber-izin "view crm chat" kalau belum ada. Dibatasi 1x per 20 detik per percakapan.
     * Panggil di dalam konteks tenant (CurrentTenant::runAs).
     */
    public function notifyAgentsNewMessage(ChatConversation $conversation, ChatMessage $message): void
    {
        if (! Cache::add('crm-chat-push:'.$conversation->id, 1, now()->addSeconds(20))) {
            return;
        }

        $ids = $conversation->user_assigned_id ? [$conversation->user_assigned_id] : $this->agentUserIds();

        if (empty($ids)) {
            return;
        }

        \VentureDrake\LaravelCrm\Support\Realtime::ping($ids, 'customer', ['conversation' => (string) $conversation->external_id]);

        $visitor = $conversation->visitor;
        $who = $visitor?->name ?: ($visitor?->phone ? '+'.$visitor->phone : $visitor?->displayName());
        $title = ($conversation->isWhatsApp() ? 'WhatsApp · ' : 'Chat · ').$who;

        Notifier::send($ids, $title, mb_strimwidth((string) $message->body, 0, 120, '…'), 'chat', ['id' => (string) $conversation->external_id]);
    }

    /** @return int[] */
    public function agentUserIds(): array
    {
        $userModel = config('auth.providers.users.model', User::class);
        $ids = [];

        foreach ($userModel::where('crm_access', 1)->get() as $user) {
            try {
                if ($user->hasPermissionTo('view crm chat')) {
                    $ids[] = $user->id;
                }
            } catch (\Throwable $e) {
                // izin belum ada / user tanpa role: lewati
            }
        }

        return $ids;
    }

    /** Beri tahu WhatsApp bahwa pesan terakhir pelanggan sudah dibaca agen (centang biru). */
    public function sendReadReceipt(ChatConversation $conversation): void
    {
        if (! $conversation->isWhatsApp() || ! $conversation->widget) {
            return;
        }

        $last = $conversation->messages()->where('sender_type', 'visitor')->whereNotNull('wa_message_id')->latest('id')->first();

        if ($last) {
            app(WhatsAppService::class)->markRead($conversation->widget, $last->wa_message_id);
        }
    }

    /**
     * Ubah percakapan jadi Lead. Pelanggan dicocokkan dulu (HP -> email -> nama) supaya tidak membuat Person ganda;
     * kalau tidak ada yang cocok baru dibuat.
     *
     * @return array{lead: Lead, already: bool}
     */
    public function convertToLead(ChatConversation $conversation, int $userId): array
    {
        if ($conversation->lead_id && $conversation->lead) {
            return ['lead' => $conversation->lead, 'already' => true];
        }

        $visitor = $conversation->visitor;
        $person = $visitor?->person;

        if (! $person && $visitor) {
            $phone = $visitor->phone ? '+'.ltrim($visitor->phone, '+') : null;

            $person = CustomerMatcher::findPersonByPhone($phone)
                ?? CustomerMatcher::findPersonByEmail($visitor->email)
                ?? ($visitor->name ? CustomerMatcher::matchPerson($visitor->name, $phone) : null);

            if (! $person && ($visitor->name || $visitor->email || $phone)) {
                $parts = $visitor->name ? explode(' ', trim($visitor->name), 2) : [];

                $person = Person::create([
                    'external_id' => \Ramsey\Uuid\Uuid::uuid4()->toString(),
                    'first_name' => $parts[0] ?? ($phone ?: 'Pelanggan'),
                    'last_name' => $parts[1] ?? null,
                    'user_owner_id' => $userId,
                    'user_created_id' => $userId,
                    'user_updated_id' => $userId,
                ]);
            }

            if ($person) {
                CustomerMatcher::attachPhone($person, $phone);

                if ($visitor->email && ! $person->emails()->exists()) {
                    CustomerMatcher::setPrimaryEmail($person, $visitor->email);
                }

                $visitor->update(['person_id' => $person->id]);
            }
        }

        $title = $visitor?->name
            ? ucfirst(trans('laravel-crm::lang.chat_lead_title', ['name' => $visitor->name]))
            : ucfirst(trans('laravel-crm::lang.chat_lead_title_unknown'));

        $lead = Lead::create([
            'external_id' => \Ramsey\Uuid\Uuid::uuid4()->toString(),
            'title' => $title,
            'person_id' => $person?->id,
            'lead_status_id' => 1,
            'user_owner_id' => $userId,
            'user_created_id' => $userId,
            'user_updated_id' => $userId,
        ]);

        $conversation->update(['lead_id' => $lead->id]);

        return ['lead' => $lead, 'already' => false];
    }

    public function markRead(ChatConversation $conversation, string $forSender = 'visitor'): void
    {
        $conversation->messages()
            ->where('sender_type', $forSender)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * Mark all agent messages in the conversation as read by the visitor.
     */
    public function markReadByVisitor(ChatConversation $conversation): void
    {
        static $hasColumn = null;
        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn(config('laravel-crm.db_table_prefix').'chat_messages', 'visitor_read_at');
        }
        if (! $hasColumn) {
            return;
        }

        $conversation->messages()
            ->where('sender_type', 'user')
            ->whereNull('visitor_read_at')
            ->update(['visitor_read_at' => now()]);
    }

    /**
     * Count agent messages the visitor has NOT yet read.
     */
    public function unreadForVisitor(ChatConversation $conversation): int
    {
        static $hasColumn = null;
        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn(config('laravel-crm.db_table_prefix').'chat_messages', 'visitor_read_at');
        }
        if (! $hasColumn) {
            return 0;
        }

        return $conversation->messages()
            ->where('sender_type', 'user')
            ->whereNull('visitor_read_at')
            ->count();
    }

    public function close(ChatConversation $conversation): void
    {
        $conversation->update([
            'status' => 'closed',
            'closed_at' => now(),
        ]);
    }

    /**
     * Count CRM agents who were active in the last 15 minutes.
     * Uses the `last_online_at` column updated by LastOnlineAt middleware.
     */
    public function agentsOnlineCount(): int
    {
        try {
            $model = config('auth.providers.users.model');

            return \VentureDrake\LaravelCrm\Support\TenantUsers::only($model::query())
                ->where('crm_access', 1)
                ->where('last_online_at', '>=', now()->subMinutes(15))
                ->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Append an automated offline system message to the conversation.
     * Only creates one per conversation to avoid spamming the visitor.
     */
    public function sendOfflineAutoReply(ChatConversation $conversation): ?ChatMessage
    {
        $alreadySent = $conversation->messages()
            ->where('sender_type', 'system')
            ->exists();

        if ($alreadySent) {
            return null;
        }

        return ChatMessage::create([
            'chat_conversation_id' => $conversation->id,
            'team_id' => $conversation->team_id,
            'sender_type' => 'system',
            'sender_id' => null,
            'body' => trans('laravel-crm::lang.chat_offline_auto_reply'),
        ]);
    }

    /**
     * Email all Owner-role CRM users when a visitor (who has provided their
     * name/email) sends their first message in a conversation.
     * Only fires once per conversation.
     */
    public function notifyOwnersChatRequest(ChatConversation $conversation, ChatMessage $message): void
    {
        try {
            $roleTable = config('permission.table_names.roles', 'roles');
            $modelHasRoles = config('permission.table_names.model_has_roles', 'model_has_roles');
            $morphKey = config('permission.column_names.model_morph_key', 'model_id');

            $ownerRoleId = DB::table($roleTable)
                ->where('name', 'Owner')
                ->where('crm_role', 1)
                ->value('id');

            if (! $ownerRoleId) {
                return;
            }

            $userIds = DB::table($modelHasRoles)
                ->where('role_id', $ownerRoleId)
                ->pluck($morphKey);

            if ($userIds->isEmpty()) {
                return;
            }

            $userModel = config('auth.providers.users.model', User::class);
            $owners = $userModel::whereIn('id', $userIds)
                ->where('crm_access', 1)
                ->whereNotNull('email')
                ->get();

            foreach ($owners as $owner) {
                Mail::to($owner)->send(
                    new ChatRequestInitiated($conversation, $conversation->visitor, $message)
                );
            }
        } catch (\Exception $e) {
            Log::warning('[laravel-crm] Chat request initiated notification failed: '.$e->getMessage());
        }
    }

    /**
     * Email all Owner-role CRM users about a missed chat message.
     * Fires once per conversation (guarded by sendOfflineAutoReply check).
     */
    public function notifyOwnersMissedChat(ChatConversation $conversation, ChatMessage $message): void
    {
        try {
            $roleTable = config('permission.table_names.roles', 'roles');
            $modelHasRoles = config('permission.table_names.model_has_roles', 'model_has_roles');
            $morphKey = config('permission.column_names.model_morph_key', 'model_id');

            $ownerRoleId = DB::table($roleTable)
                ->where('name', 'Owner')
                ->where('crm_role', 1)
                ->value('id');

            if (! $ownerRoleId) {
                return;
            }

            $userIds = DB::table($modelHasRoles)
                ->where('role_id', $ownerRoleId)
                ->pluck($morphKey);

            if ($userIds->isEmpty()) {
                return;
            }

            $userModel = config('auth.providers.users.model', User::class);
            $owners = $userModel::whereIn('id', $userIds)
                ->where('crm_access', 1)
                ->whereNotNull('email')
                ->get();

            foreach ($owners as $owner) {
                Mail::to($owner)->send(
                    new MissedChatNotification($conversation, $conversation->visitor, $message)
                );
            }
        } catch (\Exception $e) {
            Log::warning('[laravel-crm] Missed chat notification failed: '.$e->getMessage());
        }
    }

    /**
     * Record a page view for the visitor. De-dupes against the latest entry —
     * we don't insert if the URL matches the most recent view.
     */
    public function recordPageView(ChatVisitor $visitor, ?string $url, ?string $title = null): ?ChatVisitorPageView
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        // Cap field lengths defensively
        $url = mb_substr($url, 0, 2048);
        $title = $title !== null ? mb_substr(trim($title), 0, 512) : null;

        // Skip silently if the page-views table hasn't been migrated yet on the host.
        if (! Schema::hasTable(config('laravel-crm.db_table_prefix').'chat_visitor_page_views')) {
            return null;
        }

        $latest = $visitor->pageViews()->first();
        if ($latest && $latest->url === $url) {
            // Same page — just bump viewed_at so "current page" stays accurate
            $latest->update(['viewed_at' => now()]);

            return $latest;
        }

        return ChatVisitorPageView::create([
            'chat_visitor_id' => $visitor->id,
            'team_id' => $visitor->team_id,
            'url' => $url,
            'title' => $title,
            'viewed_at' => now(),
        ]);
    }
}
