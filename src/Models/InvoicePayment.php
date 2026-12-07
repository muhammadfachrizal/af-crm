<?php

namespace VentureDrake\LaravelCrm\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class InvoicePayment extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const METHODS = [
        'cash' => 'Tunai',
        'transfer' => 'Transfer',
        'qris' => 'QRIS',
        'card' => 'Kartu',
        'other' => 'Lainnya',
        'legacy' => 'Saldo awal',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'paid_at' => 'datetime',
        'is_opening' => 'boolean',
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'invoice_payments';
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    /** Nominal dalam satuan mata uang (bukan sen). */
    public function getAmountValueAttribute(): float
    {
        return round($this->attributes['amount'] / 100, 2);
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
