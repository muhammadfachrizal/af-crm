<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class CommissionEntry extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $casts = ['rate' => 'float'];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'commission_entries';
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function plan()
    {
        return $this->belongsTo(CommissionPlan::class, 'commission_plan_id');
    }

    public function payout()
    {
        return $this->belongsTo(CommissionPayout::class, 'commission_payout_id');
    }
}
