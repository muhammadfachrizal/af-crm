<?php

namespace VentureDrake\LaravelCrm\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class CommissionPlan extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const BASES = [
        'invoice_paid' => 'Invoice lunas (komisi cair saat invoice lunas penuh)',
        'payment' => 'Tiap pembayaran masuk (komisi ikut cicilan)',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'tiers' => 'array',
        'rate' => 'float',
        'excl_tax' => 'boolean',
        'is_active' => 'boolean',
        'starts_at' => 'date',
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'commission_plans';
    }

    public function assignments()
    {
        return $this->hasMany(CommissionAssignment::class);
    }
}
