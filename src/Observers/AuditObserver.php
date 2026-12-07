<?php

namespace VentureDrake\LaravelCrm\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use VentureDrake\LaravelCrm\Models\AuditLog;

/**
 * Mencatat siapa mengubah apa pada data penting (lead, deal, quote, order, invoice, pembayaran, pelanggan, produk, dst).
 * Aman: kegagalan mencatat tidak pernah mengganggu proses utama.
 */
class AuditObserver
{
    /** Kolom yang tidak perlu dicatat (teknis / turunan). */
    protected const IGNORE = [
        'id', 'created_at', 'updated_at', 'deleted_at', 'external_id', 'remember_token', 'password',
        'user_created_id', 'user_updated_id', 'user_deleted_id', 'user_restored_id', 'tenant_id', 'team_id',
        'number', 'prefix',
    ];

    /** Kolom uang yang disimpan dalam sen: dicatat dalam satuan mata uang supaya terbaca. */
    protected const MONEY = ['total', 'subtotal', 'discount', 'tax', 'amount', 'amount_due', 'amount_paid', 'price', 'unit_price'];

    public function created(Model $model): void
    {
        $this->log($model, 'created', $this->snapshot($model, $model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = [];

        foreach ($model->getChanges() as $field => $new) {
            if (in_array($field, self::IGNORE, true)) {
                continue;
            }

            $changes[$field] = [$this->value($model, $field, $model->getRawOriginal($field)), $this->value($model, $field, $new)];
        }

        if ($changes) {
            $this->log($model, 'updated', $changes);
        }
    }

    public function deleted(Model $model): void
    {
        $this->log($model, 'deleted', null);
    }

    public function restored(Model $model): void
    {
        $this->log($model, 'restored', null);
    }

    protected function snapshot(Model $model, array $attributes): array
    {
        $out = [];

        foreach ($attributes as $field => $value) {
            if (in_array($field, self::IGNORE, true) || $value === null || $value === '') {
                continue;
            }

            $out[$field] = [null, $this->value($model, $field, $value)];
        }

        return $out;
    }

    protected function value(Model $model, string $field, $value)
    {
        if (in_array($field, $this->encrypted($model), true)) {
            return $value === null ? null : '(terenkripsi)';
        }

        if (in_array($field, self::MONEY, true) && is_numeric($value)) {
            return round($value / 100, 2);
        }

        if (is_string($value) && mb_strlen($value) > 300) {
            return mb_substr($value, 0, 300).'…';
        }

        return $value;
    }

    /** Kolom terenkripsi tidak boleh bocor sebagai teks biasa di log. */
    protected function encrypted(Model $model): array
    {
        try {
            return (fn () => $this->encryptable ?? [])->call($model);
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function log(Model $model, string $event, ?array $changes): void
    {
        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'auditable_type' => $model->getMorphClass(),
                'auditable_id' => $model->getKey(),
                'event' => $event,
                'changes' => $changes,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] Audit log gagal: '.$e->getMessage());
        }
    }
}
