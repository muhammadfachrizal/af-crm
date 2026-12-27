<?php

namespace VentureDrake\LaravelCrm\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Colekan" realtime ke satu pengguna: ada pesan / panggilan / sinyal baru. Isinya sengaja minim; klien langsung
 * mengambil data terbaru lewat API yang sudah ada (jadi hak akses tetap dicek server). ShouldBroadcastNow = tanpa antrean.
 */
class CrmRealtimePing implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(public int $userId, public string $kind, public array $data = [])
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('crm.user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'ping';
    }

    public function broadcastWith(): array
    {
        return ['kind' => $this->kind] + $this->data;
    }
}
