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
            && (bool) auth()->user()->can('view crm chat')
            && ! request()->routeIs('laravel-crm.chat.*');
    }

    public function render()
    {
        $count = 0;

        if ($this->visible) {
            try {
                $count = (int) ChatMessage::where('sender_type', 'visitor')
                    ->whereNull('read_at')
                    ->whereHas('conversation', fn ($q) => $q->where('status', '!=', 'closed'))
                    ->count();
            } catch (\Throwable $e) {
                $count = 0;
            }
        }

        return view('laravel-crm::livewire.chat.chat-fab', ['count' => $count]);
    }
}
