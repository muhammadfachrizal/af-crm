<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class CommissionPayout extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = [
        'period_from' => 'date',
        'period_to' => 'date',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'commission_payouts';
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    public function entries()
    {
        return $this->hasMany(CommissionEntry::class, 'commission_payout_id');
    }
}
