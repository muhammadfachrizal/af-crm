<?php

namespace VentureDrake\LaravelCrm\Services;

use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\TeamCall;
use VentureDrake\LaravelCrm\Models\TeamCallSignal;
use VentureDrake\LaravelCrm\Models\TeamMessage;
use VentureDrake\LaravelCrm\Support\Notifier;
use VentureDrake\LaravelCrm\Support\Realtime;

/**
 * Panggilan suara antar pengguna (WebRTC). Server hanya jadi "sinyal": menyimpan status panggilan dan meneruskan
 * offer/answer/ICE antar peserta (klien polling). Suara mengalir langsung antar perangkat (peer-to-peer) lewat STUN/TURN.
 */
class CallService
{
    public const RING_SECONDS = 45;

    protected function userModel(): string
    {
        return config('auth.providers.users.model');
    }

    /** Daftar ICE server untuk klien. TURN opsional (perlu bila jaringan memblokir koneksi langsung). */
    public function iceServers(int $userId): array
    {
        $cfg = (array) config('laravel-crm.calls', []);
        $servers = [['urls' => (array) ($cfg['stun'] ?? ['stun:stun.l.google.com:19302'])]];

        $turnUrls = (array) ($cfg['turn_urls'] ?? []);

        if ($turnUrls) {
            if (! empty($cfg['turn_secret'])) {
                // Kredensial sementara ala coturn "use-auth-secret" (TURN REST API)
                $username = (time() + 86400).':'.$userId;
                $servers[] = ['urls' => $turnUrls, 'username' => $username, 'credential' => base64_encode(hash_hmac('sha1', $username, $cfg['turn_secret'], true))];
            } elseif (! empty($cfg['turn_username'])) {
                $servers[] = ['urls' => $turnUrls, 'username' => $cfg['turn_username'], 'credential' => $cfg['turn_password'] ?? ''];
            }
        }

        return $servers;
    }

    /** @throws \DomainException */
    public function start(int $callerId, int $calleeId): TeamCall
    {
        if ($callerId === $calleeId) {
            throw new \DomainException('Tidak bisa menelepon diri sendiri.');
        }

        $callee = \VentureDrake\LaravelCrm\Support\TenantUsers::only($this->userModel()::query())->where('id', $calleeId)->where('crm_access', 1)->first();

        if (! $callee) {
            throw new \DomainException('Pengguna tidak ditemukan.');
        }

        $this->expireStale();

        if (TeamCall::whereIn('status', ['ringing', 'accepted'])->where(fn ($q) => $q->whereIn('caller_id', [$callerId, $calleeId])->orWhereIn('callee_id', [$callerId, $calleeId]))->exists()) {
            throw new \DomainException('Salah satu pihak sedang dalam panggilan lain.');
        }

        $thread = app(TeamChatService::class)->directThread($callerId, $calleeId);

        $call = TeamCall::create([
            'external_id' => (string) Str::uuid(),
            'team_thread_id' => $thread->id,
            'caller_id' => $callerId,
            'callee_id' => $calleeId,
            'status' => 'ringing',
        ]);

        app(TeamChatService::class)->system($thread, 'Panggilan suara', $call->id, $callerId);

        Realtime::ping([$calleeId], 'call', ['call' => (string) $call->external_id, 'status' => 'ringing', 'caller_name' => (string) $this->userModel()::find($callerId)?->name]);

        $caller = $this->userModel()::find($callerId);
        Notifier::send([$calleeId], 'Panggilan dari '.($caller?->name ?? 'rekan'), 'Ketuk untuk menjawab', 'call', ['id' => (string) $call->external_id, 'thread' => (string) $thread->external_id]);

        return $call;
    }

    public function accept(TeamCall $call, int $userId): TeamCall
    {
        $this->expireStale();
        $call->refresh();

        if ((int) $call->callee_id !== $userId || $call->status !== 'ringing') {
            throw new \DomainException('Panggilan sudah tidak tersedia.');
        }

        $call->forceFill(['status' => 'accepted', 'answered_at' => now()])->save();

        Realtime::ping([(int) $call->caller_id], 'call', ['call' => (string) $call->external_id, 'status' => 'accepted']);

        return $call;
    }

    public function decline(TeamCall $call, int $userId): TeamCall
    {
        if ((int) $call->callee_id !== $userId || $call->status !== 'ringing') {
            throw new \DomainException('Panggilan sudah tidak tersedia.');
        }

        return $this->finish($call, 'declined');
    }

    /** Akhiri / batalkan. Penelepon sebelum diangkat = dibatalkan; setelah diangkat = selesai. */
    public function end(TeamCall $call, int $userId): TeamCall
    {
        abort_unless($call->involves($userId), 403);

        if (! $call->isActive()) {
            return $call;
        }

        return $this->finish($call, $call->status === 'ringing' ? ((int) $call->caller_id === $userId ? 'cancelled' : 'declined') : 'ended');
    }

    protected function finish(TeamCall $call, string $status): TeamCall
    {
        $call->forceFill(['status' => $status, 'ended_at' => now()])->save();

        Realtime::ping([(int) $call->caller_id, (int) $call->callee_id], 'call', ['call' => (string) $call->external_id, 'status' => $status]);

        $duration = $call->answered_at ? (int) $call->answered_at->diffInSeconds($call->ended_at) : 0;

        $label = match ($status) {
            'ended' => 'Panggilan suara · '.sprintf('%d:%02d', intdiv($duration, 60), $duration % 60),
            'declined' => 'Panggilan ditolak',
            'cancelled' => 'Panggilan dibatalkan',
            'missed' => 'Panggilan tak terjawab',
            default => 'Panggilan suara',
        };

        TeamMessage::where('team_call_id', $call->id)->update(['body' => $label]);

        if ($status === 'missed' || $status === 'cancelled') {
            Notifier::send([(int) $call->callee_id], 'Panggilan tak terjawab', 'Dari '.($call->caller?->name ?? 'rekan'), 'team_chat', ['id' => (string) optional($call->team_thread_id ? \VentureDrake\LaravelCrm\Models\TeamThread::find($call->team_thread_id) : null)?->external_id]);
        }

        return $call;
    }

    /** Panggilan berdering terlalu lama = tak terjawab. */
    public function expireStale(): void
    {
        $stale = TeamCall::where('status', 'ringing')->where('created_at', '<', now()->subSeconds(self::RING_SECONDS))->get();

        foreach ($stale as $call) {
            $this->finish($call, 'missed');
        }

        // panggilan tersambung yang tidak pernah diakhiri (aplikasi mati) ditutup setelah 3 jam
        foreach (TeamCall::where('status', 'accepted')->where('answered_at', '<', now()->subHours(3))->get() as $call) {
            $this->finish($call, 'ended');
        }
    }

    public function signal(TeamCall $call, int $userId, string $type, string $payload): TeamCallSignal
    {
        abort_unless($call->involves($userId), 403);

        if (! $call->isActive()) {
            throw new \DomainException('Panggilan sudah berakhir.');
        }

        $signal = TeamCallSignal::create([
            'team_call_id' => $call->id,
            'from_user_id' => $userId,
            'to_user_id' => $call->otherUserId($userId),
            'type' => $type,
            'payload' => $payload,
            'created_at' => now(),
        ]);

        Realtime::ping([$call->otherUserId($userId)], 'signal', ['call' => (string) $call->external_id]);

        return $signal;
    }

    /**
     * Polling klien. Tanpa callId: hanya cek panggilan masuk. Dengan callId: status panggilan + sinyal baru untuk user ini.
     *
     * @return array{incoming: ?array, call: ?array, signals: array}
     */
    public function poll(int $userId, ?string $callExternalId, int $afterSignalId = 0): array
    {
        $this->expireStale();

        $incoming = TeamCall::where('callee_id', $userId)->where('status', 'ringing')->with('caller:id,name')->latest('id')->first();

        $out = ['incoming' => null, 'call' => null, 'signals' => []];

        if ($incoming) {
            $out['incoming'] = ['id' => $incoming->external_id, 'caller_id' => $incoming->caller_id, 'caller_name' => $incoming->caller?->name];
        }

        if ($callExternalId) {
            $call = TeamCall::where('external_id', $callExternalId)->first();

            if ($call && $call->involves($userId)) {
                $out['call'] = ['id' => $call->external_id, 'status' => $call->status, 'other_user_id' => $call->otherUserId($userId)];
                $out['signals'] = TeamCallSignal::where('team_call_id', $call->id)->where('to_user_id', $userId)->where('id', '>', $afterSignalId)
                    ->orderBy('id')->get(['id', 'type', 'payload'])->map(fn ($s) => ['id' => $s->id, 'type' => $s->type, 'payload' => $s->payload])->all();
            }
        }

        return $out;
    }
}
