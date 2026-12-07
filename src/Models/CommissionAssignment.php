<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class CommissionAssignment extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'commission_assignments';
    }

    public function plan()
    {
        return $this->belongsTo(CommissionPlan::class, 'commission_plan_id');
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }
}
