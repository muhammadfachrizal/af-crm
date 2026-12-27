<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\ChatConversation;
use VentureDrake\LaravelCrm\Models\ChatMessage;
use VentureDrake\LaravelCrm\Services\ChatService;

/**
 * Inbox chat untuk mobile: saluran website (widget) dan WhatsApp dalam satu daftar.
 * Izin mengikuti web: "view crm chat" untuk melihat, "reply crm chat" untuk membalas/mengubah.
 */
class ChatConversationController extends ApiController
{
    public function __construct(private ChatService $chat)
    {
    }

    // GET chats?status=active|open|pending|closed|all&mine=1&channel=web|whatsapp&search=
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ChatConversation::class);

        $query = ChatConversation::query()
            ->with(['visitor.person', 'latestMessage', 'assignedToUser'])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_type', 'visitor')->whereNull('read_at')]);

        $status = $request->input('status', 'active');
        if ($status === 'active') {
            $query->where('status', '!=', 'closed');
        } elseif (in_array($status, ['open', 'pending', 'closed'], true)) {
            $query->where('status', $status);
        }

        if ($request->boolean('mine')) {
            $query->where('user_assigned_id', $request->user()->id);
        }

        if (in_array($request->input('channel'), ['web', 'whatsapp'], true)) {
            $query->where('channel', $request->input('channel'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('chat_id', 'like', $term)
                    ->orWhereHas('visitor', fn ($v) => $v->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term));
            });
        }

        $page = $query
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($c) => $this->conversationArray($c))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    // POST chats/start  {phone, name?, template, language?, params?[]}  -> mulai chat WhatsApp lewat template
    public function start(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('reply crm chat'), 403);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:120'],
            'template' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => ['nullable', 'string', 'max:10'],
            'params' => ['nullable', 'array', 'max:10'],
            'params.*' => ['nullable', 'string', 'max:300'],
        ]);

        $widget = \VentureDrake\LaravelCrm\Models\ChatWidget::where('channel', 'whatsapp')->where('is_active', true)->first();

        if (! $widget) {
            return response()->json(['message' => 'Saluran WhatsApp belum dipasang. Lihat panduan WHATSAPP_SETUP.md (crm:whatsapp-setup).'], 422);
        }

        try {
            $conversation = $this->chat->startWhatsApp(
                $widget,
                $data['phone'],
                $data['name'] ?? null,
                $data['template'],
                $data['language'] ?? 'id',
                array_values(array_filter($data['params'] ?? [], fn ($p) => $p !== null && $p !== '')),
                $request->user()->id
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $conversation->load(['visitor.person', 'latestMessage', 'assignedToUser', 'lead']);

        return response()->json(['data' => $this->conversationArray($conversation, true)], 201);
    }

    // GET chats/unread-count  -> untuk badge di menu
    public function unreadCount(): JsonResponse
    {
        $this->authorize('viewAny', ChatConversation::class);

        $base = ChatMessage::query()->where('sender_type', 'visitor')->whereNull('read_at')
            ->whereHas('conversation', fn ($q) => $q->where('status', '!=', 'closed'));

        return response()->json(['data' => [
            'messages' => (clone $base)->count(),
            'conversations' => (clone $base)->distinct('chat_conversation_id')->count('chat_conversation_id'),
        ]]);
    }

    // GET chats/quick-replies
    public function quickReplies(): JsonResponse
    {
        $this->authorize('viewAny', ChatConversation::class);

        return response()->json(['data' => \VentureDrake\LaravelCrm\Models\ChatQuickReply::orderBy('title')->get(['id', 'title', 'body'])]);
    }

    // GET chats/media/{message}
    public function media(int $message)
    {
        $m = ChatMessage::findOrFail($message);
        $this->authorize('view', $m->conversation);
        abort_unless($m->media_path, 404);

        $inline = str_starts_with((string) $m->media_mime, 'image/') && $m->media_mime !== 'image/svg+xml';

        return \Illuminate\Support\Facades\Storage::disk('local')->response($m->media_path, $m->media_name, [
            'Content-Type' => $m->media_mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    // GET chats/{chat}?after_id=123  (tanpa after_id: 100 pesan terakhir)
    public function show(Request $request, ChatConversation $chat): JsonResponse
    {
        $this->authorize('view', $chat);

        $chat->load(['visitor.person', 'latestMessage', 'assignedToUser', 'lead']);
        $chat->loadCount(['messages as unread_count' => fn ($q) => $q->where('sender_type', 'visitor')->whereNull('read_at')]);

        if ($request->filled('after_id')) {
            $messages = $chat->messages()->reorder('id')->where('id', '>', (int) $request->input('after_id'))->limit(200)->get();
        } else {
            $messages = $chat->messages()->reorder('id', 'desc')->limit(100)->get()->reverse()->values();
        }

        return response()->json(['data' => $this->conversationArray($chat, true) + [
            'messages' => $messages->map(fn ($m) => $this->messageArray($m))->values(),
        ]]);
    }

    // POST chats/{chat}/messages  {body}
    public function reply(Request $request, ChatConversation $chat): JsonResponse
    {
        $this->authorize('reply', $chat);

        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        try {
            $message = $this->chat->sendAgentMessage($chat, $request->user()->id, trim($data['body']));
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'wa_window_closed'], 422);
        }

        if ($chat->status === 'closed') {
            $chat->update(['status' => 'open', 'closed_at' => null]);
        }

        return response()->json(['data' => $this->messageArray($message->fresh())], 201);
    }

    // POST chats/{chat}/read
    public function read(ChatConversation $chat): JsonResponse
    {
        $this->authorize('view', $chat);

        if ($chat->unreadForAgents() > 0) {
            $this->chat->markRead($chat, 'visitor');
            $this->chat->sendReadReceipt($chat);
        }

        return response()->json(['data' => ['ok' => true]]);
    }

    // POST chats/{chat}/close
    public function close(ChatConversation $chat): JsonResponse
    {
        $this->authorize('update', $chat);
        $this->chat->close($chat);

        return response()->json(['data' => $this->conversationArray($chat->fresh(['visitor.person', 'latestMessage', 'assignedToUser']))]);
    }

    // POST chats/{chat}/reopen
    public function reopen(ChatConversation $chat): JsonResponse
    {
        $this->authorize('update', $chat);
        $chat->update(['status' => 'open', 'closed_at' => null]);

        return response()->json(['data' => $this->conversationArray($chat->fresh(['visitor.person', 'latestMessage', 'assignedToUser']))]);
    }

    // POST chats/{chat}/assign  {user_id?}  (kosong = ke saya, user_id=0 -> lepas)
    public function assign(Request $request, ChatConversation $chat): JsonResponse
    {
        $this->authorize('update', $chat);

        $request->validate(['user_id' => ['nullable', 'integer', 'min:0']]);

        $target = $request->has('user_id') ? (int) $request->input('user_id') : $request->user()->id;

        if ($target > 0 && ! User::whereKey($target)->exists()) {
            return response()->json(['message' => 'User tidak ditemukan.'], 422);
        }

        $chat->update(['user_assigned_id' => $target > 0 ? $target : null]);

        return response()->json(['data' => $this->conversationArray($chat->fresh(['visitor.person', 'latestMessage', 'assignedToUser']))]);
    }

    // POST chats/{chat}/convert-to-lead
    public function convertToLead(Request $request, ChatConversation $chat): JsonResponse
    {
        $this->authorize('update', $chat);

        $result = $this->chat->convertToLead($chat, $request->user()->id);

        return response()->json(['data' => [
            'lead_id' => $result['lead']->external_id,
            'already_converted' => $result['already'],
        ]], $result['already'] ? 200 : 201);
    }

    // ------------------------------------------------------------ serializer

    private function conversationArray(ChatConversation $c, bool $detail = false): array
    {
        $visitor = $c->visitor;
        $last = $c->latestMessage;

        $out = [
            'id' => $c->external_id,
            'chat_id' => $c->chat_id,
            'channel' => $c->channel ?: 'web',
            'status' => $c->status,
            'unread_count' => (int) ($c->unread_count ?? 0),
            'last_message_at' => ($c->last_message_at ?? $c->created_at)?->toIso8601String(),
            'assigned_to' => $c->assignedToUser ? ['id' => $c->assignedToUser->id, 'name' => $c->assignedToUser->name] : null,
            'visitor' => $visitor ? [
                'name' => $visitor->displayName(),
                'email' => $visitor->email,
                'phone' => $visitor->phone ? '+'.ltrim($visitor->phone, '+') : null,
                'online' => $visitor->isOnline(),
                'person_id' => $visitor->person?->external_id,
                'person_name' => $visitor->person?->name,
            ] : null,
            'last_message' => $last ? [
                'body' => $last->body,
                'sender_type' => $last->sender_type,
                'created_at' => $last->created_at?->toIso8601String(),
            ] : null,
        ];

        if ($detail) {
            $expires = $c->replyWindowExpiresAt();
            $out['lead_id'] = $c->lead?->external_id;
            $out['current_url'] = $visitor?->current_url;
            $out['reply_window'] = [
                'open' => $expires === null || $expires->isFuture(),
                'expires_at' => $expires?->toIso8601String(), // null = tanpa batas (saluran website)
            ];
        }

        return $out;
    }

    private function messageArray(ChatMessage $m): array
    {
        return [
            'id' => $m->id,
            'sender_type' => $m->sender_type, // visitor | user | system
            'sender_name' => $m->senderName(),
            'body' => $m->body,
            'created_at' => $m->created_at?->toIso8601String(),
            'status' => $m->delivery_status, // sent | delivered | read | failed (WhatsApp)
            'error' => $m->delivery_error,
            'media' => $m->media_path ? ['id' => $m->id, 'name' => $m->media_name, 'is_image' => str_starts_with((string) $m->media_mime, 'image/')] : null,
        ];
    }
}
