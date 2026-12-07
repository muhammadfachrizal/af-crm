<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;
use App\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use VentureDrake\LaravelCrm\Traits\BelongsToTeams;
use VentureDrake\LaravelCrm\Traits\HasGlobalSettings;
use VentureDrake\LaravelCrm\Traits\SearchFilters;

class ChatConversation extends Model
{
    use BelongsToTenant;
    use BelongsToTeams;
    use HasGlobalSettings;
    use SearchFilters;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'last_message_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    protected $searchable = ['subject', 'chat_id'];

    public function getSearchable()
    {
        return $this->searchable;
    }

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'chat_conversations';
    }

    public function widget()
    {
        return $this->belongsTo(ChatWidget::class, 'chat_widget_id');
    }

    public function visitor()
    {
        return $this->belongsTo(ChatVisitor::class, 'chat_visitor_id');
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class)->orderBy('created_at');
    }

    public function latestMessage()
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }

    public function assignedToUser()
    {
        return $this->belongsTo(User::class, 'user_assigned_id');
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function unreadForAgents(): int
    {
        return $this->messages()->where('sender_type', 'visitor')->whereNull('read_at')->count();
    }

    public function unreadForVisitor(): int
    {
        static $hasColumn = null;
        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn(config('laravel-crm.db_table_prefix').'chat_messages', 'visitor_read_at');
        }
        if (! $hasColumn) {
            return 0;
        }

        return $this->messages()->where('sender_type', 'user')->whereNull('visitor_read_at')->count();
    }

    /**
     * Public broadcast channel name (visitor side may not be authenticated).
     */
    public function isWhatsApp(): bool
    {
        return $this->channel === 'whatsapp';
    }

    /**
     * WhatsApp: balasan teks bebas hanya boleh dalam 24 jam sejak pesan terakhir pelanggan.
     * Di luar itu Meta mewajibkan template yang disetujui (belum didukung di versi ini).
     * Saluran lain: selalu terbuka (null).
     */
    public function replyWindowExpiresAt(): ?\Illuminate\Support\Carbon
    {
        if (! $this->isWhatsApp()) {
            return null;
        }

        $last = $this->messages()->where('sender_type', 'visitor')->latest('created_at')->value('created_at');

        return $last ? \Illuminate\Support\Carbon::parse($last)->addHours(24) : now()->subSecond();
    }

    public function canReply(): bool
    {
        $expires = $this->replyWindowExpiresAt();

        return $expires === null || $expires->isFuture();
    }

    public function channelName(): string
    {
        return 'crm-chat.'.$this->external_id;
    }
}
