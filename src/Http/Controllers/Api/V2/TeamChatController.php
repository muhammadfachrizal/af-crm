<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use VentureDrake\LaravelCrm\Models\TeamMessage;
use VentureDrake\LaravelCrm\Models\TeamThread;
use VentureDrake\LaravelCrm\Services\TeamChatService;

/** Chat antar pengguna. Dipakai oleh mobile (API, token) dan web (sesi) lewat route yang berbeda. */
class TeamChatController extends ApiController
{
    public function __construct(private TeamChatService $chat)
    {
    }

    private function row(TeamThread $thread, int $userId): ?array
    {
        foreach ($this->chat->threadsFor($userId) as $r) {
            if ($r['id'] === $thread->external_id) {
                unset($r['thread_pk']);

                return $r;
            }
        }

        return null;
    }

    // GET team-chat/users
    public function users(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->chat->directory($request->user()->id)->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values()]);
    }

    // GET team-chat/threads?search=
    public function index(Request $request): JsonResponse
    {
        $rows = collect($this->chat->threadsFor($request->user()->id, $request->input('search')))->map(function ($r) {
            unset($r['thread_pk']);

            return $r;
        })->values();

        return response()->json(['data' => $rows]);
    }

    // GET team-chat/unread
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['data' => ['team' => $this->chat->unreadTotal($request->user()->id)]]);
    }

    // POST team-chat/direct {user_id}
    public function direct(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);

        try {
            $thread = $this->chat->directThread($request->user()->id, (int) $data['user_id']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->row($thread, $request->user()->id)], 201);
    }

    // POST team-chat/groups {name, user_ids[]}
    public function group(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'user_ids' => ['required', 'array', 'min:2', 'max:100'],
            'user_ids.*' => ['integer'],
        ]);

        try {
            $thread = $this->chat->createGroup($request->user()->id, $data['name'], $data['user_ids']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->row($thread, $request->user()->id)], 201);
    }

    // GET team-chat/threads/{thread}?after_id=
    public function show(Request $request, TeamThread $thread): JsonResponse
    {
        $uid = $request->user()->id;
        $messages = $this->chat->messages($thread, $uid, $request->filled('after_id') ? (int) $request->input('after_id') : null, $request->filled('before_id') ? (int) $request->input('before_id') : null);

        return response()->json(['data' => ['thread' => $this->row($thread, $uid), 'messages' => $messages]]);
    }

    // POST team-chat/threads/{thread}/messages {body}
    public function send(Request $request, TeamThread $thread): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        try {
            $message = $this->chat->send($thread, $request->user()->id, $data['body']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['id' => $message->id]], 201);
    }

    // POST team-chat/threads/{thread}/attachments  (multipart: file, caption?)
    public function attach(Request $request, TeamThread $thread): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,mp3,m4a,wav,mp4'],
            'caption' => ['nullable', 'string', 'max:1000'],
        ], [
            'file.max' => 'Ukuran berkas maksimal 10 MB.',
            'file.mimes' => 'Jenis berkas tidak diizinkan (gambar, PDF, Office, teks/CSV, zip, audio, mp4).',
        ]);

        $message = $this->chat->sendAttachment($thread, $request->user()->id, $request->file('file'), $data['caption'] ?? null);

        return response()->json(['data' => ['id' => $message->id]], 201);
    }

    // GET team-chat/messages/{message}/file
    public function file(Request $request, TeamMessage $message)
    {
        $this->chat->authorize($message->thread, $request->user()->id);

        abort_unless($message->attachment_path, 404);

        $disk = Storage::disk($this->chat->disk());
        abort_unless($disk->exists($message->attachment_path), 404);

        $inline = TeamChatService::isImageMime($message->attachment_mime);

        return $disk->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => $message->attachment_mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ], $inline ? 'inline' : 'attachment');
    }

    // POST team-chat/threads/{thread}/read
    public function read(Request $request, TeamThread $thread): JsonResponse
    {
        $this->chat->markRead($thread, $request->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    // POST team-chat/threads/{thread}/leave
    public function leave(Request $request, TeamThread $thread): JsonResponse
    {
        $this->chat->leave($thread, $request->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    // POST team-chat/threads/{thread}/members {user_ids[]}
    public function addMembers(Request $request, TeamThread $thread): JsonResponse
    {
        $data = $request->validate(['user_ids' => ['required', 'array', 'min:1'], 'user_ids.*' => ['integer']]);
        $this->chat->addMembers($thread, $request->user()->id, $data['user_ids']);

        return response()->json(['data' => $this->row($thread, $request->user()->id)]);
    }
}
