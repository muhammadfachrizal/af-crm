<?php

namespace VentureDrake\LaravelCrm\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Exceptions\ApprovalRequired;
use VentureDrake\LaravelCrm\Models\Approval;
use VentureDrake\LaravelCrm\Models\ApprovalRule;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\Order;
use VentureDrake\LaravelCrm\Models\Quote;
use VentureDrake\LaravelCrm\Support\Notifier;

/**
 * Persetujuan diskon. Aturan: dokumen (quote/order/invoice) yang diskonnya di atas ambang % harus disetujui
 * sebelum dikirim / di-accept / diubah jadi invoice. Persetujuan hanya berlaku untuk angka diskon yang disetujui:
 * kalau diskon atau subtotal diubah lagi, harus diminta ulang.
 */
class ApprovalService
{
    public function typeOf(Model $doc): ?string
    {
        return match (true) {
            $doc instanceof Quote => 'quote',
            $doc instanceof Order => 'order',
            $doc instanceof Invoice => 'invoice',
            default => null,
        };
    }

    /** @return array{percent: float, discount: int, subtotal: int} (sen) */
    public function stats(Model $doc): array
    {
        $discount = (int) $doc->getRawOriginal('discount');
        $subtotal = (int) $doc->getRawOriginal('subtotal');

        if ($subtotal <= 0) {
            $subtotal = (int) $doc->getRawOriginal('total') + $discount; // subtotal sebelum diskon
        }

        return [
            'percent' => $subtotal > 0 ? round($discount / $subtotal * 100, 2) : 0.0,
            'discount' => $discount,
            'subtotal' => $subtotal,
        ];
    }

    /** Aturan aktif yang berlaku untuk jenis dokumen & persentase ini (ambang tertinggi yang terlewati). */
    public function ruleFor(string $type, float $percent): ?ApprovalRule
    {
        return ApprovalRule::query()
            ->where('is_active', true)
            ->where('threshold_percent', '<=', $percent)
            ->get()
            ->filter(fn (ApprovalRule $r) => in_array($type, $r->document_types ?? [], true))
            ->sortByDesc('threshold_percent')
            ->first();
    }

    /**
     * Pastikan tindakan boleh dilanjutkan. Kalau butuh persetujuan: buat permintaan (sekali) lalu lempar ApprovalRequired.
     *
     * @throws ApprovalRequired
     */
    public function gate(Model $doc, string $action, ?int $userId = null): void
    {
        $type = $this->typeOf($doc);

        if (! $type) {
            return;
        }

        $s = $this->stats($doc);
        $rule = $s['percent'] > 0 ? $this->ruleFor($type, $s['percent']) : null;

        if (! $rule) {
            return;
        }

        $base = Approval::query()
            ->where('approvable_type', $doc->getMorphClass())
            ->where('approvable_id', $doc->getKey())
            ->where('discount_amount', $s['discount'])
            ->where('subtotal', $s['subtotal']);

        if ((clone $base)->where('status', 'approved')->exists()) {
            return;
        }

        $pending = (clone $base)->where('status', 'pending')->first();

        if (! $pending) {
            // permintaan lama untuk angka yang sudah berubah tidak berlaku lagi
            Approval::where('approvable_type', $doc->getMorphClass())
                ->where('approvable_id', $doc->getKey())
                ->where('status', 'pending')
                ->update(['status' => 'superseded']);

            $pending = Approval::create([
                'external_id' => (string) Str::uuid(),
                'approval_rule_id' => $rule->id,
                'approvable_type' => $doc->getMorphClass(),
                'approvable_id' => $doc->getKey(),
                'action' => $action,
                'requested_by' => $userId,
                'status' => 'pending',
                'discount_percent' => $s['percent'],
                'discount_amount' => $s['discount'],
                'subtotal' => $s['subtotal'],
            ]);

            $label = strtoupper($type).' '.($doc->quote_id ?? $doc->order_id ?? $doc->invoice_id ?? $doc->getKey());
            $ids = array_values(array_diff($this->approverIds($rule), [$userId]));

            if ($ids) {
                Notifier::send($ids, 'Persetujuan diskon dibutuhkan', "{$label}: diskon {$s['percent']}% (batas {$rule->threshold_percent}%).", 'approval', ['id' => $pending->external_id]);
            }
        }

        throw new ApprovalRequired(
            $pending,
            "Diskon {$s['percent']}% melebihi batas {$rule->threshold_percent}%. Permintaan persetujuan sudah dikirim ke approver; coba lagi setelah disetujui."
        );
    }

    /** @return int[] user yang berhak memutuskan untuk aturan ini */
    public function approverIds(ApprovalRule $rule): array
    {
        $userModel = config('auth.providers.users.model');

        if ($rule->approver_user_id) {
            return [(int) $rule->approver_user_id];
        }

        $ids = [];

        $users = $rule->approver_role
            ? $userModel::role($rule->approver_role)->where('crm_access', 1)->get()
            : $userModel::where('crm_access', 1)->get();

        foreach ($users as $u) {
            try {
                if ($rule->approver_role || $u->hasPermissionTo('edit crm settings')) {
                    $ids[] = (int) $u->id;
                }
            } catch (\Throwable $e) {
                // izin belum ada: lewati
            }
        }

        return $ids;
    }

    public function canDecide(Approval $approval, $user): bool
    {
        if (! $user || $approval->status !== 'pending' || ! $approval->rule) {
            return false;
        }

        $ids = $this->approverIds($approval->rule);

        if (! in_array((int) $user->id, $ids, true)) {
            return false;
        }

        // Tidak boleh menyetujui permintaan sendiri, kecuali memang satu-satunya approver.
        if ((int) $approval->requested_by === (int) $user->id && count(array_diff($ids, [(int) $user->id])) > 0) {
            return false;
        }

        return true;
    }

    /** @throws \DomainException */
    public function decide(Approval $approval, $user, bool $approve, ?string $note = null): Approval
    {
        if (! $this->canDecide($approval, $user)) {
            throw new \DomainException('Kamu tidak berhak memutuskan permintaan ini (atau sudah diputuskan).');
        }

        $approval->forceFill([
            'status' => $approve ? 'approved' : 'rejected',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => $note ?: null,
        ])->save();

        if ($approval->requested_by) {
            $doc = $approval->approvable;
            $label = strtoupper($this->typeOf($doc) ?? 'dokumen').' '.($doc->quote_id ?? $doc->order_id ?? $doc->invoice_id ?? '');

            Notifier::send(
                [(int) $approval->requested_by],
                $approve ? 'Diskon disetujui' : 'Diskon ditolak',
                trim("{$label} oleh {$user->name}".($note ? ": {$note}" : '')),
                'approval',
                ['id' => $approval->external_id]
            );
        }

        return $approval;
    }
}
