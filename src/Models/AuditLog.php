<?php

namespace VentureDrake\LaravelCrm\Models;

use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class AuditLog extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    /** Nama pendek => kelas model yang dicatat dan boleh dilihat riwayatnya. */
    public const TYPES = [
        'lead' => Lead::class,
        'deal' => Deal::class,
        'quote' => Quote::class,
        'order' => Order::class,
        'invoice' => Invoice::class,
        'person' => Person::class,
        'organization' => Organization::class,
        'product' => Product::class,
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'audit_logs';
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    public function auditable()
    {
        return $this->morphTo('auditable');
    }
}
