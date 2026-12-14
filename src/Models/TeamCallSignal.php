<?php

namespace VentureDrake\LaravelCrm\Models;

class TeamCallSignal extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'team_call_signals';
    }
}
