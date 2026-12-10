<?php

namespace VentureDrake\LaravelCrm\Support;

use VentureDrake\LaravelCrm\Models\ChatMessage;

/** Jumlah pesan chat belum dibaca (percakapan yang belum ditutup) untuk badge menu / tombol chat. */
class ChatUnread
{
    protected static ?int $cached = null;

    public static function count(): int
    {
        if (static::$cached !== null) {
            return static::$cached;
        }

        try {
            if (! auth()->check() || ! auth()->user()->can('view crm chat')) {
                return static::$cached = 0;
            }

            return static::$cached = (int) ChatMessage::where('sender_type', 'visitor')
                ->whereNull('read_at')
                ->whereHas('conversation', fn ($q) => $q->where('status', '!=', 'closed'))
                ->count();
        } catch (\Throwable $e) {
            return static::$cached = 0;
        }
    }
}
