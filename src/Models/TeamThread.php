<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class TeamThread extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = ['last_message_at' => 'datetime'];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'team_threads';
    }

    public function getRouteKeyName()
    {
        return 'external_id';
    }

    public function members()
    {
        return $this->hasMany(TeamThreadMember::class);
    }

    public function messages()
    {
        return $this->hasMany(TeamMessage::class);
    }

    public function lastMessage()
    {
        return $this->hasOne(TeamMessage::class)->latestOfMany();
    }

    public function isGroup(): bool
    {
        return $this->type === 'group';
    }
}
