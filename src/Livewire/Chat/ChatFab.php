<?php

namespace VentureDrake\LaravelCrm\Livewire\Chat;

use Livewire\Component;
use VentureDrake\LaravelCrm\Models\ChatMessage;

/** Tombol chat melayang di kanan bawah (dengan badge belum dibaca). Disembunyikan di halaman chat sendiri. */
class ChatFab extends Component
{
    public bool $visible = false;

    public function mount(): void
    {
        $this->visible = auth()->check()
            && ! request()->routeIs('laravel-crm.chat.*')
            && ! request()->routeIs('laravel-crm.team-chat.*');
    }

    public function render()
    {
        $count = 0;

        if ($this->visible) {
            try {
                // chat tim + chat pelanggan (yang terakhir hanya untuk yang berizin)
                $count = app(\VentureDrake\LaravelCrm\Services\TeamChatService::class)->unreadTotal((int) auth()->id());

                if (auth()->user()->can('view crm chat')) {
                    $count += (int) ChatMessage::where('sender_type', 'visitor')
                        ->whereNull('read_at')
                        ->whereHas('conversation', fn ($q) => $q->where('status', '!=', 'closed'))
                        ->count();
                }
            } catch (\Throwable $e) {
                $count = 0;
            }
        }

        return view('laravel-crm::livewire.chat.chat-fab', ['count' => $count]);
    }
}
