<?php

namespace VentureDrake\LaravelCrm\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\InvoicePayment;

/**
 * Pembayaran invoice berbasis ledger: tiap pembayaran = satu baris, sisa tagihan dihitung dari total - jumlah pembayaran.
 * Mendukung bayar sebagian / dicicil. Kolom invoices.amount_paid / amount_due / fully_paid_at selalu diturunkan dari ledger
 * (jadi dashboard dan laporan lama tetap benar). Semua nominal di database dalam sen.
 */
class PaymentService
{
    /** SQL: sisa tagihan sebuah invoice (sen). Dipakai laporan piutang. */
    public const OUTSTANDING_SQL = 'CASE WHEN amount_due IS NULL OR amount_due < 0 THEN COALESCE(total, 0) ELSE amount_due END';

    /** Sisa tagihan dalam sen. */
    public function outstanding(Invoice $invoice): int
    {
        if ($invoice->fully_paid_at) {
            return 0;
        }

        $due = $invoice->getRawOriginal('amount_due');

        return ($due === null || (int) $due < 0) ? (int) $invoice->getRawOriginal('total') : (int) $due;
    }

    /**
     * @throws \DomainException nominal tidak valid / melebihi sisa tagihan
     */
    public function record(
        Invoice $invoice,
        float $amount,
        string $method = 'transfer',
        ?Carbon $paidAt = null,
        ?string $reference = null,
        ?string $notes = null,
        ?int $userId = null
    ): InvoicePayment {
        return DB::transaction(function () use ($invoice, $amount, $method, $paidAt, $reference, $notes, $userId) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            $this->ensureOpening($locked);

            $cents = (int) round($amount * 100);

            if ($cents <= 0) {
                throw new \DomainException('Nominal pembayaran harus lebih dari 0.');
            }

            $outstanding = $this->outstanding($locked->fresh());

            if ($cents > $outstanding) {
                throw new \DomainException('Nominal melebihi sisa tagihan ('.number_format($outstanding / 100, 2, ',', '.').').');
            }

            $payment = InvoicePayment::create([
                'external_id' => (string) Str::uuid(),
                'invoice_id' => $locked->id,
                'amount' => $cents,
                'method' => array_key_exists($method, InvoicePayment::METHODS) && $method !== 'legacy' ? $method : 'other',
                'paid_at' => $paidAt ?? now(),
                'reference' => $reference ?: null,
                'notes' => $notes ?: null,
                'user_id' => $userId,
            ]);

            $this->recalc($locked);

            return $payment;
        });
    }

    /**
     * Batalkan (void) satu pembayaran. Saldo awal tidak boleh dibatalkan.
     *
     * @throws \DomainException
     */
    public function void(InvoicePayment $payment): void
    {
        if ($payment->is_opening) {
            throw new \DomainException('Saldo awal (pembayaran sebelum fitur ini ada) tidak bisa dibatalkan.');
        }

        DB::transaction(function () use ($payment) {
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $payment->delete();
            $this->recalc($invoice);
        });
    }

    /** Hitung ulang kolom turunan di invoice dari ledger. Ditulis langsung ke DB (nominal sudah dalam sen). */
    public function recalc(Invoice $invoice): void
    {
        $paid = (int) InvoicePayment::where('invoice_id', $invoice->id)->sum('amount');
        $total = (int) DB::table($invoice->getTable())->where('id', $invoice->id)->value('total');
        $due = max($total - $paid, 0);
        $lastPaidAt = InvoicePayment::where('invoice_id', $invoice->id)->max('paid_at');

        DB::table($invoice->getTable())->where('id', $invoice->id)->update([
            'amount_paid' => $paid,
            'amount_due' => $due,
            'fully_paid_at' => ($total > 0 && $due <= 0) ? ($lastPaidAt ?: now()) : null,
            'updated_at' => now(),
        ]);

        // Komisi mengikuti keadaan pembayaran (diakui saat lunas / per pembayaran, dibalik saat dibatalkan)
        app(CommissionService::class)->syncInvoice($invoice);
    }

    /**
     * Invoice yang sudah dibayar sebelum ledger ada (amount_paid terisi, belum ada baris pembayaran):
     * jadikan satu baris "saldo awal" supaya hitungan tidak berubah.
     */
    public function ensureOpening(Invoice $invoice): void
    {
        if (InvoicePayment::withTrashed()->where('invoice_id', $invoice->id)->exists()) {
            return;
        }

        $paid = (int) $invoice->getRawOriginal('amount_paid');

        if ($paid <= 0) {
            return;
        }

        InvoicePayment::create([
            'external_id' => (string) Str::uuid(),
            'invoice_id' => $invoice->id,
            'amount' => $paid,
            'method' => 'legacy',
            'paid_at' => $invoice->fully_paid_at ?? $invoice->updated_at ?? now(),
            'notes' => 'Pembayaran tercatat sebelum riwayat pembayaran tersedia.',
            'is_opening' => true,
        ]);
    }

    /**
     * Laporan piutang (aging). Mengembalikan ringkasan per kelompok umur dan daftar invoice.
     *
     * @return array{summary: array, buckets: array, customers: array, invoices: array}
     */
    public function receivables(?int $ownerId = null, int $limit = 200): array
    {
        $query = Invoice::query()
            ->whereNull('fully_paid_at')
            ->whereRaw(self::OUTSTANDING_SQL.' > 0')
            ->with(['person', 'organization']);

        if ($ownerId) {
            $query->where('user_owner_id', $ownerId);
        }

        $today = now()->startOfDay();
        $buckets = [
            'current' => ['label' => 'Belum jatuh tempo', 'count' => 0, 'amount' => 0],
            'd1_30' => ['label' => '1-30 hari', 'count' => 0, 'amount' => 0],
            'd31_60' => ['label' => '31-60 hari', 'count' => 0, 'amount' => 0],
            'd61_90' => ['label' => '61-90 hari', 'count' => 0, 'amount' => 0],
            'd90p' => ['label' => '> 90 hari', 'count' => 0, 'amount' => 0],
        ];
        $customers = [];
        $rows = [];
        $total = 0;
        $overdue = 0;

        foreach ($query->orderBy('due_date')->get() as $invoice) {
            $out = $this->outstanding($invoice);
            $days = $invoice->due_date ? max((int) $invoice->due_date->copy()->startOfDay()->diffInDays($today, false), 0) : 0;
            $isOverdue = $invoice->due_date && $invoice->due_date->copy()->startOfDay()->lt($today);

            $key = ! $isOverdue ? 'current' : ($days <= 30 ? 'd1_30' : ($days <= 60 ? 'd31_60' : ($days <= 90 ? 'd61_90' : 'd90p')));
            $buckets[$key]['count']++;
            $buckets[$key]['amount'] += $out;

            $total += $out;
            $overdue += $isOverdue ? $out : 0;

            $name = $invoice->organization?->name ?? $invoice->person?->name ?? 'Tanpa nama';
            $customers[$name] = ($customers[$name] ?? ['name' => $name, 'invoices' => 0, 'amount' => 0]);
            $customers[$name]['invoices']++;
            $customers[$name]['amount'] += $out;

            $rows[] = [
                'id' => $invoice->external_id,
                'pk' => $invoice->id,
                'invoice_id' => $invoice->invoice_id,
                'customer' => $name,
                'due_date' => $invoice->due_date?->toDateString(),
                'days_overdue' => $isOverdue ? $days : 0,
                'bucket' => $key,
                'total' => round(((int) $invoice->getRawOriginal('total')) / 100, 2),
                'outstanding' => round($out / 100, 2),
                'currency' => $invoice->currency,
            ];
        }

        usort($customers, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        foreach ($buckets as $k => $b) {
            $buckets[$k]['amount'] = round($b['amount'] / 100, 2);
        }

        return [
            'summary' => [
                'total_outstanding' => round($total / 100, 2),
                'total_overdue' => round($overdue / 100, 2),
                'invoice_count' => count($rows),
                'overdue_count' => count(array_filter($rows, fn ($r) => $r['days_overdue'] > 0)),
            ],
            'buckets' => $buckets,
            'customers' => array_map(fn ($c) => ['name' => $c['name'], 'invoices' => $c['invoices'], 'amount' => round($c['amount'] / 100, 2)], array_slice($customers, 0, 10)),
            'invoices' => array_slice($rows, 0, $limit),
        ];
    }
}
