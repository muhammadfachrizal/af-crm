<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class TeamCall extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = ['answered_at' => 'datetime', 'ended_at' => 'datetime'];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'team_calls';
    }

    public function getRouteKeyName()
    {
        return 'external_id';
    }

    public function caller()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'caller_id');
    }

    public function callee()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'callee_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['ringing', 'accepted'], true);
    }

    public function involves(int $userId): bool
    {
        return in_array($userId, [(int) $this->caller_id, (int) $this->callee_id], true);
    }

    public function otherUserId(int $userId): int
    {
        return (int) ((int) $this->caller_id === $userId ? $this->callee_id : $this->caller_id);
    }
}
