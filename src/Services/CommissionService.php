<?php

namespace VentureDrake\LaravelCrm\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\CommissionAssignment;
use VentureDrake\LaravelCrm\Models\CommissionEntry;
use VentureDrake\LaravelCrm\Models\CommissionPayout;
use VentureDrake\LaravelCrm\Models\CommissionPlan;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\InvoicePayment;
use VentureDrake\LaravelCrm\Models\SalesTarget;
use VentureDrake\LaravelCrm\Support\Notifier;

/**
 * Komisi, payout, dan performa agen.
 *
 * Agen = pemilik invoice (user_owner_id). Setiap agen punya satu skema (CommissionAssignment).
 * Basis per skema:
 *   - invoice_paid : satu komisi saat invoice lunas penuh (dibalik kalau pembayaran dibatalkan sehingga tidak lunas lagi)
 *   - payment      : komisi proporsional tiap pembayaran masuk (dibalik kalau pembayaran itu dibatalkan)
 * Buku komisi (commission_entries) tidak pernah diubah/dihapus: koreksi = baris pembalikan (negatif). Komisi yang sudah
 * dibayarkan lalu dibalik akan terpotong di payout berikutnya. Semua nominal dalam sen.
 */
class CommissionService
{
    public function planFor(int $userId): ?CommissionPlan
    {
        $assignment = CommissionAssignment::where('user_id', $userId)->first();

        $plan = $assignment ? CommissionPlan::find($assignment->commission_plan_id) : null;

        return $plan && $plan->is_active ? $plan : null;
    }

    // ===================================================================== pengakuan komisi

    /** Samakan buku komisi sebuah invoice dengan keadaan pembayarannya. Idempotent; dipanggil setiap pembayaran berubah. */
    public function syncInvoice(Invoice $invoice): void
    {
        try {
            DB::transaction(fn () => $this->sync($invoice->fresh()));
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] Sinkron komisi gagal: '.$e->getMessage());
        }
    }

    protected function sync(?Invoice $invoice): void
    {
        if (! $invoice || ! $invoice->user_owner_id) {
            return;
        }

        $userId = (int) $invoice->user_owner_id;

        // 1) Balik komisi yang dasarnya sudah hilang (pembayaran dibatalkan / invoice tidak lunas lagi)
        $reversed = CommissionEntry::where('invoice_id', $invoice->id)->where('type', 'reversal')->pluck('reverses_entry_id')->filter()->all();

        $active = CommissionEntry::where('invoice_id', $invoice->id)->where('type', 'accrual')->whereNotIn('id', $reversed ?: [0])->get();

        foreach ($active as $entry) {
            $stillValid = $entry->invoice_payment_id
                ? InvoicePayment::find($entry->invoice_payment_id) !== null
                : $invoice->fully_paid_at !== null;

            if (! $stillValid) {
                $this->reverse($entry, $entry->invoice_payment_id ? 'Pembayaran dibatalkan' : 'Invoice tidak lunas lagi');
            }
        }

        // 2) Akui komisi baru
        $plan = $this->planFor($userId);

        if (! $plan) {
            return;
        }

        $startsAt = $plan->starts_at?->copy()->startOfDay();
        $ratio = $this->netRatio($invoice, $plan);

        if ($plan->basis === 'payment') {
            $payments = InvoicePayment::where('invoice_id', $invoice->id)->where('is_opening', false)->orderBy('paid_at')->get();

            foreach ($payments as $payment) {
                if ($startsAt && $payment->paid_at->lt($startsAt)) {
                    continue;
                }

                if (CommissionEntry::where('invoice_payment_id', $payment->id)->where('type', 'accrual')->exists()) {
                    continue;
                }

                $this->accrue($plan, $userId, $invoice, $payment, (int) round($payment->amount * $ratio), $payment->paid_at, 'Pembayaran masuk');
            }

            return;
        }

        // basis invoice lunas
        if (! $invoice->fully_paid_at || ($startsAt && $invoice->fully_paid_at->lt($startsAt))) {
            return;
        }

        $hasActive = CommissionEntry::where('invoice_id', $invoice->id)->where('type', 'accrual')->whereNull('invoice_payment_id')
            ->whereNotIn('id', $reversed ?: [0])->exists();

        if (! $hasActive) {
            $net = (int) round(((int) $invoice->getRawOriginal('total')) * $ratio);
            $this->accrue($plan, $userId, $invoice, null, $net, $invoice->fully_paid_at, 'Invoice lunas');
        }
    }

    /** Porsi dasar komisi dari total invoice (tanpa pajak bila skema meminta). */
    protected function netRatio(Invoice $invoice, CommissionPlan $plan): float
    {
        $total = (int) $invoice->getRawOriginal('total');

        if (! $plan->excl_tax || $total <= 0) {
            return 1.0;
        }

        return max(($total - (int) $invoice->getRawOriginal('tax')) / $total, 0);
    }

    protected function accrue(CommissionPlan $plan, int $userId, Invoice $invoice, ?InvoicePayment $payment, int $base, Carbon $at, string $note): void
    {
        if ($base <= 0) {
            return;
        }

        $period = $at->format('Y-m');
        $before = (int) CommissionEntry::where('user_id', $userId)->where('commission_plan_id', $plan->id)->where('period', $period)->sum('base_amount');
        [$amount, $effective] = $this->compute($plan, $before, $base);

        CommissionEntry::create([
            'external_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'commission_plan_id' => $plan->id,
            'invoice_id' => $invoice->id,
            'invoice_payment_id' => $payment?->id,
            'type' => 'accrual',
            'base_amount' => $base,
            'rate' => $effective,
            'amount' => $amount,
            'period' => $period,
            'note' => $note.' '.($invoice->invoice_id ?? ''),
        ]);
    }

    protected function reverse(CommissionEntry $entry, string $note): void
    {
        CommissionEntry::create([
            'external_id' => (string) Str::uuid(),
            'user_id' => $entry->user_id,
            'commission_plan_id' => $entry->commission_plan_id,
            'invoice_id' => $entry->invoice_id,
            'invoice_payment_id' => $entry->invoice_payment_id,
            'reverses_entry_id' => $entry->id,
            'type' => 'reversal',
            'base_amount' => -$entry->base_amount,
            'rate' => $entry->rate,
            'amount' => -$entry->amount,
            'period' => now()->format('Y-m'),
            'note' => $note,
        ]);
    }

    /**
     * @return array{0: int, 1: float} [komisi dalam sen, persen efektif]
     */
    public function compute(CommissionPlan $plan, int $baseBefore, int $baseAdd): array
    {
        if ($baseAdd <= 0) {
            return [0, 0.0];
        }

        if ($plan->calc !== 'tiered' || empty($plan->tiers)) {
            return [(int) round($baseAdd * $plan->rate / 100), (float) $plan->rate];
        }

        // Bertingkat marginal per bulan: tiap tingkat hanya berlaku untuk porsi di atas ambang "from" (satuan mata uang).
        $tiers = collect($plan->tiers)->map(fn ($t) => ['from' => (int) round(((float) ($t['from'] ?? 0)) * 100), 'rate' => (float) ($t['rate'] ?? 0)])->sortBy('from')->values()->all();

        $start = $baseBefore;
        $end = $baseBefore + $baseAdd;
        $amount = 0.0;

        foreach ($tiers as $i => $tier) {
            $lo = max($start, $tier['from']);
            $hi = isset($tiers[$i + 1]) ? min($end, $tiers[$i + 1]['from']) : $end;

            if ($hi > $lo) {
                $amount += ($hi - $lo) * $tier['rate'] / 100;
            }
        }

        return [(int) round($amount), round($amount / $baseAdd * 100, 3)];
    }

    // ===================================================================== payout

    /**
     * Buat draf payout per agen dari semua komisi yang belum masuk payout sampai tanggal $to.
     * Agen dengan saldo <= 0 (mis. terpotong pembalikan) dilewati: saldonya terbawa ke payout berikutnya.
     *
     * @return array{created: int, skipped: int}
     */
    public function generatePayouts(Carbon $from, Carbon $to, ?array $userIds, ?int $by): array
    {
        $out = ['created' => 0, 'skipped' => 0];

        $query = CommissionEntry::whereNull('commission_payout_id')->where('created_at', '<=', $to->copy()->endOfDay());

        if ($userIds) {
            $query->whereIn('user_id', $userIds);
        }

        foreach ($query->get()->groupBy('user_id') as $userId => $entries) {
            $total = (int) $entries->sum('amount');

            if ($total <= 0) {
                $out['skipped']++;

                continue;
            }

            DB::transaction(function () use ($userId, $entries, $total, $from, $to, $by) {
                $payout = CommissionPayout::create([
                    'external_id' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'period_from' => $from->toDateString(),
                    'period_to' => $to->toDateString(),
                    'total' => $total,
                    'status' => 'draft',
                    'created_by' => $by,
                ]);

                CommissionEntry::whereIn('id', $entries->pluck('id'))->update(['commission_payout_id' => $payout->id]);
            });

            $out['created']++;
        }

        return $out;
    }

    /** @throws \DomainException */
    public function approve(CommissionPayout $payout, int $userId): void
    {
        if ($payout->status !== 'draft') {
            throw new \DomainException('Hanya draf yang bisa disetujui.');
        }

        $payout->forceFill(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => now()])->save();
    }

    /** @throws \DomainException */
    public function markPaid(CommissionPayout $payout, ?string $reference, ?Carbon $paidAt = null): void
    {
        if ($payout->status !== 'approved') {
            throw new \DomainException('Payout harus disetujui dulu sebelum ditandai dibayar.');
        }

        $payout->forceFill(['status' => 'paid', 'paid_at' => $paidAt ?? now(), 'paid_reference' => $reference ?: null])->save();

        Notifier::send([(int) $payout->user_id], 'Komisi dibayarkan', 'Komisi '.number_format($payout->total / 100, 0, ',', '.').' sudah dibayarkan.', 'commission', ['id' => (string) $payout->external_id]);
    }

    /** Hapus draf: komisinya kembali "belum masuk payout". */
    public function deleteDraft(CommissionPayout $payout): void
    {
        if ($payout->status !== 'draft') {
            throw new \DomainException('Hanya draf yang bisa dihapus.');
        }

        DB::transaction(function () use ($payout) {
            CommissionEntry::where('commission_payout_id', $payout->id)->update(['commission_payout_id' => null]);
            $payout->delete();
        });
    }

    // ===================================================================== performa

    /** Penjualan terbayar (tanpa pajak, sen) milik seorang agen pada satu bulan, per user. @return array<int,int> */
    public function achievedByUser(string $period, ?int $onlyUser = null): array
    {
        $start = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $payments = InvoicePayment::query()
            ->where('is_opening', false)
            ->whereBetween('paid_at', [$start, $end])
            ->with('invoice:id,user_owner_id,total,tax')
            ->get();

        $by = [];

        foreach ($payments as $p) {
            $inv = $p->invoice;

            if (! $inv || ! $inv->user_owner_id || ($onlyUser && (int) $inv->user_owner_id !== $onlyUser)) {
                continue;
            }

            $total = (int) $inv->getRawOriginal('total');
            $ratio = $total > 0 ? max(($total - (int) $inv->getRawOriginal('tax')) / $total, 0) : 1;
            $by[(int) $inv->user_owner_id] = ($by[(int) $inv->user_owner_id] ?? 0) + (int) round($p->amount * $ratio);
        }

        return $by;
    }

    public function targetFor(int $userId, string $period): int
    {
        return (int) SalesTarget::where('user_id', $userId)->where('period', $period)->value('amount');
    }

    /** Ringkasan komisi & performa seorang agen. Semua nominal dalam satuan mata uang (bukan sen). */
    public function summary(int $userId, string $period): array
    {
        $achieved = $this->achievedByUser($period, $userId)[$userId] ?? 0;
        $target = $this->targetFor($userId, $period);
        $plan = $this->planFor($userId);

        $earned = (int) CommissionEntry::where('user_id', $userId)->where('period', $period)->sum('amount');
        $open = (int) CommissionEntry::where('user_id', $userId)->whereNull('commission_payout_id')->sum('amount');
        $paid = (int) CommissionPayout::where('user_id', $userId)->where('status', 'paid')->sum('total');

        return [
            'period' => $period,
            'plan' => $plan ? ['name' => $plan->name, 'basis' => $plan->basis, 'calc' => $plan->calc, 'rate' => $plan->rate] : null,
            'achieved' => round($achieved / 100, 2),
            'target' => round($target / 100, 2),
            'percent' => $target > 0 ? round($achieved / $target * 100, 1) : null,
            'commission_period' => round($earned / 100, 2),
            'commission_open' => round($open / 100, 2),
            'commission_paid_total' => round($paid / 100, 2),
        ];
    }

    /** Peringkat agen pada satu bulan, urut penjualan terbayar. */
    public function leaderboard(string $period): array
    {
        $achieved = $this->achievedByUser($period);
        $targets = SalesTarget::where('period', $period)->pluck('amount', 'user_id')->all();
        $earned = CommissionEntry::where('period', $period)->selectRaw('user_id, SUM(amount) as total')->groupBy('user_id')->pluck('total', 'user_id')->all();

        $userIds = array_values(array_unique(array_merge(array_keys($achieved), array_keys($targets))));
        $userModel = config('auth.providers.users.model');
        $names = $userModel::whereIn('id', $userIds)->pluck('name', 'id');

        $rows = [];

        foreach ($userIds as $id) {
            $a = (int) ($achieved[$id] ?? 0);
            $t = (int) ($targets[$id] ?? 0);

            $rows[] = [
                'user_id' => $id,
                'name' => $names[$id] ?? 'User #'.$id,
                'achieved' => round($a / 100, 2),
                'target' => round($t / 100, 2),
                'percent' => $t > 0 ? round($a / $t * 100, 1) : null,
                'commission' => round(((int) ($earned[$id] ?? 0)) / 100, 2),
            ];
        }

        usort($rows, fn ($x, $y) => $y['achieved'] <=> $x['achieved']);

        foreach ($rows as $i => $r) {
            $rows[$i]['rank'] = $i + 1;
        }

        return $rows;
    }
}
