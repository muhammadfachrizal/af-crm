<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class TeamThreadMember extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = ['left_at' => 'datetime'];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'team_thread_members';
    }

    public function thread()
    {
        return $this->belongsTo(TeamThread::class, 'team_thread_id');
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }
}
