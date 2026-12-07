<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class Approval extends Model
{
    use BelongsToTenant;

    public const ACTIONS = ['send' => 'Kirim', 'accept' => 'Setujui (accept)', 'convert' => 'Ubah ke invoice'];

    protected $guarded = ['id'];

    protected $casts = [
        'decided_at' => 'datetime',
        'discount_percent' => 'float',
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'approvals';
    }

    public function rule()
    {
        return $this->belongsTo(ApprovalRule::class, 'approval_rule_id');
    }

    public function approvable()
    {
        return $this->morphTo('approvable');
    }

    public function requester()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'decided_by');
    }
}
