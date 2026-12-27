<?php

namespace VentureDrake\LaravelCrm\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\TeamMessage;
use VentureDrake\LaravelCrm\Models\TeamThread;
use VentureDrake\LaravelCrm\Models\TeamThreadMember;
use VentureDrake\LaravelCrm\Support\Notifier;
use VentureDrake\LaravelCrm\Support\Realtime;

/** Chat antar pengguna: percakapan langsung dan grup. */
class TeamChatService
{
    protected function userModel(): string
    {
        return config('auth.providers.users.model');
    }

    /** Pengguna yang bisa diajak chat (punya akses CRM), selain diri sendiri. */
    public function directory(int $exceptUserId)
    {
        return \VentureDrake\LaravelCrm\Support\TenantUsers::only($this->userModel()::query())->where('crm_access', 1)->where('id', '!=', $exceptUserId)->orderBy('name')->get(['id', 'name', 'email']);
    }

    public function directThread(int $userId, int $otherId): TeamThread
    {
        if ($userId === $otherId || ! \VentureDrake\LaravelCrm\Support\TenantUsers::only($this->userModel()::query())->where('id', $otherId)->where('crm_access', 1)->exists()) {
            throw new \DomainException('Pengguna tidak ditemukan.');
        }

        $key = min($userId, $otherId).':'.max($userId, $otherId);
        $thread = TeamThread::where('type', 'direct')->where('direct_key', $key)->first();

        if ($thread) {
            return $thread;
        }

        return DB::transaction(function () use ($userId, $otherId, $key) {
            $thread = TeamThread::create([
                'external_id' => (string) Str::uuid(),
                'type' => 'direct',
                'direct_key' => $key,
                'created_by' => $userId,
            ]);

            foreach ([$userId, $otherId] as $id) {
                TeamThreadMember::create(['team_thread_id' => $thread->id, 'user_id' => $id]);
            }

            return $thread;
        });
    }

    /** @param int[] $userIds */
    public function createGroup(int $creatorId, string $name, array $userIds): TeamThread
    {
        $ids = collect($userIds)->map(fn ($i) => (int) $i)->push($creatorId)->unique()->values();
        $valid = \VentureDrake\LaravelCrm\Support\TenantUsers::only($this->userModel()::query())->whereIn('id', $ids)->where('crm_access', 1)->pluck('id')->push($creatorId)->unique()->values();

        if ($valid->count() < 3) {
            throw new \DomainException('Grup butuh minimal 3 anggota (termasuk kamu). Untuk 2 orang pakai chat langsung.');
        }

        return DB::transaction(function () use ($creatorId, $name, $valid) {
            $thread = TeamThread::create([
                'external_id' => (string) Str::uuid(),
                'type' => 'group',
                'name' => trim($name) ?: 'Grup baru',
                'created_by' => $creatorId,
            ]);

            foreach ($valid as $id) {
                TeamThreadMember::create(['team_thread_id' => $thread->id, 'user_id' => (int) $id, 'role' => (int) $id === $creatorId ? 'admin' : 'member']);
            }

            $this->system($thread, 'Grup dibuat');

            return $thread;
        });
    }

    public function member(TeamThread $thread, int $userId): ?TeamThreadMember
    {
        return TeamThreadMember::where('team_thread_id', $thread->id)->where('user_id', $userId)->whereNull('left_at')->first();
    }

    public function authorize(TeamThread $thread, int $userId): TeamThreadMember
    {
        $member = $this->member($thread, $userId);

        abort_unless($member, 403, 'Kamu bukan anggota percakapan ini.');

        return $member;
    }

    // ------------------------------------------------------------------ pesan

    public function send(TeamThread $thread, int $userId, string $body): TeamMessage
    {
        $this->authorize($thread, $userId);

        $body = trim($body);

        if ($body === '') {
            throw new \DomainException('Pesan kosong.');
        }

        $message = TeamMessage::create([
            'external_id' => (string) Str::uuid(),
            'team_thread_id' => $thread->id,
            'user_id' => $userId,
            'type' => 'text',
            'body' => $body,
        ]);

        $thread->forceFill(['last_message_at' => now()])->saveQuietly();

        // pengirim otomatis dianggap sudah membaca sampai pesannya sendiri
        TeamThreadMember::where('team_thread_id', $thread->id)->where('user_id', $userId)->update(['last_read_message_id' => $message->id]);

        $this->notifyOthers($thread, $userId, $body);

        return $message;
    }

    public function disk(): string
    {
        return (string) config('laravel-crm.team_chat.disk', config('filesystems.default', 'local'));
    }

    /** Kirim gambar / dokumen (maks. 10 MB, tipe dibatasi di controller). Disimpan di disk privat dan disajikan lewat controller yang mengecek keanggotaan. */
    public function sendAttachment(TeamThread $thread, int $userId, UploadedFile $file, ?string $caption = null): TeamMessage
    {
        $this->authorize($thread, $userId);

        $path = Storage::disk($this->disk())->putFile('crm/team-chat/'.$thread->id, $file);

        $message = TeamMessage::create([
            'external_id' => (string) Str::uuid(),
            'team_thread_id' => $thread->id,
            'user_id' => $userId,
            'type' => 'text',
            'body' => trim((string) $caption),
            'attachment_path' => $path,
            'attachment_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'attachment_mime' => $file->getMimeType() ?: $file->getClientMimeType(),
            'attachment_size' => $file->getSize(),
        ]);

        $thread->forceFill(['last_message_at' => now()])->saveQuietly();
        TeamThreadMember::where('team_thread_id', $thread->id)->where('user_id', $userId)->update(['last_read_message_id' => $message->id]);

        $this->notifyOthers($thread, $userId, '📎 '.$message->attachment_name.($message->body !== '' ? ' · '.$message->body : ''));

        return $message;
    }

    public static function isImageMime(?string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
    }

    public function system(TeamThread $thread, string $body, ?int $callId = null, ?int $userId = null): TeamMessage
    {
        $message = TeamMessage::create([
            'external_id' => (string) Str::uuid(),
            'team_thread_id' => $thread->id,
            'user_id' => $userId,
            'type' => $callId ? 'call' : 'system',
            'body' => $body,
            'team_call_id' => $callId,
        ]);

        $thread->forceFill(['last_message_at' => now()])->saveQuietly();

        return $message;
    }

    protected function notifyOthers(TeamThread $thread, int $senderId, string $body): void
    {
        $sender = $this->userModel()::find($senderId);
        $ids = TeamThreadMember::where('team_thread_id', $thread->id)->whereNull('left_at')->where('user_id', '!=', $senderId)->pluck('user_id')->all();

        Realtime::ping($ids, 'chat', ['thread' => (string) $thread->external_id]);

        foreach ($ids as $id) {
            // jangan membanjiri push: satu per 6 detik per penerima per percakapan
            if (! Cache::add("crm-team-push:{$thread->id}:{$id}", 1, now()->addSeconds(6))) {
                continue;
            }

            Notifier::send(
                [(int) $id],
                $thread->isGroup() ? ($thread->name.' · '.($sender?->name ?? '')) : ($sender?->name ?? 'Pesan baru'),
                mb_strimwidth($body, 0, 120, '…'),
                'team_chat',
                ['id' => (string) $thread->external_id]
            );
        }
    }

    public function markRead(TeamThread $thread, int $userId): void
    {
        $member = $this->authorize($thread, $userId);
        $last = (int) TeamMessage::where('team_thread_id', $thread->id)->max('id');

        if ($last > $member->last_read_message_id) {
            $member->forceFill(['last_read_message_id' => $last])->save();

            // pengirim melihat centang dibaca (✓✓) langsung
            Realtime::ping(TeamThreadMember::where('team_thread_id', $thread->id)->whereNull('left_at')->where('user_id', '!=', $userId)->pluck('user_id')->all(), 'chat', ['thread' => (string) $thread->external_id]);
        }
    }

    public function unreadIn(TeamThread $thread, TeamThreadMember $member, int $userId): int
    {
        return (int) TeamMessage::where('team_thread_id', $thread->id)
            ->where('id', '>', $member->last_read_message_id)
            ->whereNotNull('user_id')
            ->where('user_id', '!=', $userId)
            ->count();
    }

    public function unreadTotal(int $userId): int
    {
        try {
            $messages = (new TeamMessage)->getTable();
            $members = (new TeamThreadMember)->getTable();

            return (int) TeamMessage::query()
                ->join($members, $members.'.team_thread_id', '=', $messages.'.team_thread_id')
                ->where($members.'.user_id', $userId)
                ->whereNull($members.'.left_at')
                ->whereColumn($messages.'.id', '>', DB::raw('COALESCE('.DB::getTablePrefix().$members.'.last_read_message_id, 0)'))
                ->whereNotNull($messages.'.user_id')
                ->where($messages.'.user_id', '!=', $userId)
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    // ------------------------------------------------------------------ daftar

    /** Percakapan milik user, terbaru dulu, siap ditampilkan (nama lawan bicara/grup, pesan terakhir, belum dibaca). */
    public function threadsFor(int $userId, ?string $search = null): array
    {
        $memberships = TeamThreadMember::where('user_id', $userId)->whereNull('left_at')->get()->keyBy('team_thread_id');

        $threads = TeamThread::whereIn('id', $memberships->keys())
            ->with(['members' => fn ($q) => $q->whereNull('left_at'), 'members.user:id,name', 'lastMessage'])
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->get();

        $rows = [];

        foreach ($threads as $t) {
            $other = $t->isGroup() ? null : $t->members->firstWhere(fn ($m) => (int) $m->user_id !== $userId)?->user;
            $name = $t->isGroup() ? $t->name : ($other?->name ?? 'Pengguna');

            if ($search && ! str_contains(mb_strtolower($name), mb_strtolower($search))) {
                continue;
            }

            $rows[] = [
                'id' => $t->external_id,
                'thread_pk' => $t->id,
                'type' => $t->type,
                'name' => $name,
                'other_user_id' => $other?->id,
                'members' => $t->members->map(fn ($m) => ['id' => $m->user_id, 'name' => $m->user?->name])->values()->all(),
                'last_message' => $t->lastMessage ? [
                    'body' => $t->lastMessage->type === 'call' ? '📞 '.$t->lastMessage->body : ($t->lastMessage->attachment_path ? '📎 '.($t->lastMessage->body !== '' ? $t->lastMessage->body : $t->lastMessage->attachment_name) : $t->lastMessage->body),
                    'mine' => (int) $t->lastMessage->user_id === $userId,
                    'at' => $t->lastMessage->created_at?->toIso8601String(),
                ] : null,
                'last_at' => ($t->last_message_at ?? $t->created_at)?->toIso8601String(),
                'unread' => $this->unreadIn($t, $memberships[$t->id], $userId),
            ];
        }

        return $rows;
    }

    /**
     * Pesan sebuah percakapan. afterId = hanya yang lebih baru; tanpa itu 80 pesan terakhir.
     * "read" = true bila semua anggota lain sudah membaca pesan itu.
     */
    public function messages(TeamThread $thread, int $userId, ?int $afterId = null, ?int $beforeId = null, int $limit = 80): array
    {
        $this->authorize($thread, $userId);

        $query = TeamMessage::where('team_thread_id', $thread->id)->with('user:id,name');

        $messages = $afterId
            ? $query->where('id', '>', $afterId)->orderBy('id')->limit(200)->get()
            : $query->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))->orderByDesc('id')->limit($limit)->get()->reverse()->values();

        $others = TeamThreadMember::where('team_thread_id', $thread->id)->whereNull('left_at')->where('user_id', '!=', $userId)->pluck('last_read_message_id');
        $minRead = $others->isEmpty() ? 0 : (int) $others->min();

        return $messages->map(fn (TeamMessage $m) => [
            'id' => $m->id,
            'type' => $m->type,
            'body' => $m->body,
            'user_id' => $m->user_id,
            'user_name' => $m->user?->name,
            'mine' => (int) $m->user_id === $userId,
            'read' => (int) $m->user_id === $userId && $m->id <= $minRead,
            'call_id' => $m->team_call_id,
            'attachment' => $m->attachment_path ? [
                'id' => $m->external_id,
                'name' => $m->attachment_name,
                'mime' => $m->attachment_mime,
                'size' => (int) $m->attachment_size,
                'is_image' => static::isImageMime($m->attachment_mime),
            ] : null,
            'at' => $m->created_at?->toIso8601String(),
        ])->all();
    }

    public function leave(TeamThread $thread, int $userId): void
    {
        abort_unless($thread->isGroup(), 422, 'Hanya grup yang bisa ditinggalkan.');
        $member = $this->authorize($thread, $userId);
        $member->forceFill(['left_at' => now()])->save();

        $name = $this->userModel()::find($userId)?->name ?? 'Seseorang';
        $this->system($thread, "{$name} keluar dari grup");
    }

    /** @param int[] $userIds */
    public function addMembers(TeamThread $thread, int $byUserId, array $userIds): void
    {
        abort_unless($thread->isGroup(), 422, 'Hanya grup yang bisa ditambah anggota.');
        $this->authorize($thread, $byUserId);

        $valid = \VentureDrake\LaravelCrm\Support\TenantUsers::only($this->userModel()::query())->whereIn('id', $userIds)->where('crm_access', 1)->get(['id', 'name']);

        foreach ($valid as $u) {
            $m = TeamThreadMember::where('team_thread_id', $thread->id)->where('user_id', $u->id)->first();

            if ($m && ! $m->left_at) {
                continue;
            }

            $m ? $m->forceFill(['left_at' => null])->save() : TeamThreadMember::create(['team_thread_id' => $thread->id, 'user_id' => $u->id]);
            $this->system($thread, "{$u->name} ditambahkan");
        }
    }
}
