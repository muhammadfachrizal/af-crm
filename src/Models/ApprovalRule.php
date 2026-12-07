<?php

namespace VentureDrake\LaravelCrm\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class ApprovalRule extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const DOCUMENT_TYPES = ['quote' => 'Quote', 'order' => 'Order', 'invoice' => 'Invoice'];

    protected $guarded = ['id'];

    protected $casts = [
        'document_types' => 'array',
        'threshold_percent' => 'float',
        'is_active' => 'boolean',
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'approval_rules';
    }

    public function approverUser()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'approver_user_id');
    }
}
