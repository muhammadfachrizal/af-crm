<?php

namespace VentureDrake\LaravelCrm\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use VentureDrake\LaravelCrm\Traits\BelongsToTenant;

class AutomationRule extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const TYPES = [
        'lead_round_robin' => [
            'label' => 'Bagi lead baru ke sales secara bergiliran',
            'hint' => 'Lead baru tanpa pemilik otomatis diberikan ke anggota tim berikutnya (round-robin).',
        ],
        'follow_up_task' => [
            'label' => 'Buat tugas follow-up otomatis',
            'hint' => 'Saat lead atau deal baru dibuat, otomatis dibuatkan tugas follow-up untuk pemiliknya.',
        ],
        'stale_lead' => [
            'label' => 'Ingatkan lead yang lama tidak disentuh',
            'hint' => 'Lead terbuka yang tidak ada perubahan selama N hari diingatkan ke pemiliknya (cek tiap pagi).',
        ],
        'overdue_invoice' => [
            'label' => 'Ingatkan invoice yang lewat jatuh tempo',
            'hint' => 'Invoice belum lunas yang sudah lewat jatuh tempo diingatkan ke pemiliknya (cek tiap pagi).',
        ],
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'config' => 'array',
        'state' => 'array',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('laravel-crm.db_table_prefix').'automation_rules';
    }

    public function conf(string $key, $default = null)
    {
        return ($this->config ?? [])[$key] ?? $default;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }
}
