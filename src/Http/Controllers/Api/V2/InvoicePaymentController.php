<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\InvoicePayment;
use VentureDrake\LaravelCrm\Services\PaymentService;

/** Riwayat pembayaran sebuah invoice: lihat, catat (boleh sebagian), batalkan. */
class InvoicePaymentController extends ApiController
{
    public function __construct(private PaymentService $payments)
    {
    }

    // GET invoices/{invoice}/payments
    public function index(Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);

        $this->payments->ensureOpening($invoice);

        $rows = InvoicePayment::where('invoice_id', $invoice->id)->with('user')->orderByDesc('paid_at')->orderByDesc('id')->get();
        $invoice->refresh();

        return response()->json(['data' => [
            'summary' => $this->summary($invoice),
            'payments' => $rows->map(fn ($p) => $this->row($p))->values(),
            'methods' => collect(InvoicePayment::METHODS)->except('legacy')->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
        ]]);
    }

    // POST invoices/{invoice}/payments
    public function store(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('update', $invoice);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['nullable', Rule::in(array_keys(InvoicePayment::METHODS))],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $payment = $this->payments->record(
                $invoice,
                (float) $data['amount'],
                $data['method'] ?? 'transfer',
                isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
                $data['reference'] ?? null,
                $data['notes'] ?? null,
                $request->user()->id
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $invoice->refresh();

        return response()->json(['data' => ['payment' => $this->row($payment->load('user')), 'summary' => $this->summary($invoice)]], 201);
    }

    // DELETE invoices/{invoice}/payments/{payment}
    public function destroy(Invoice $invoice, InvoicePayment $payment): JsonResponse
    {
        $this->authorize('update', $invoice);
        abort_unless($payment->invoice_id === $invoice->id, 404);

        try {
            $this->payments->void($payment);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['summary' => $this->summary($invoice->refresh())]]);
    }

    private function summary(Invoice $invoice): array
    {
        $total = (int) $invoice->getRawOriginal('total');
        $paid = (int) $invoice->getRawOriginal('amount_paid');

        return [
            'total' => round($total / 100, 2),
            'paid' => round($paid / 100, 2),
            'outstanding' => round($this->payments->outstanding($invoice) / 100, 2),
            'fully_paid_at' => $invoice->fully_paid_at?->toIso8601String(),
            'currency' => $invoice->currency,
        ];
    }

    private function row(InvoicePayment $p): array
    {
        return [
            'id' => $p->external_id,
            'amount' => $p->amount_value,
            'method' => $p->method,
            'method_label' => $p->method_label,
            'paid_at' => $p->paid_at?->toIso8601String(),
            'reference' => $p->reference,
            'notes' => $p->notes,
            'by' => $p->user?->name,
            'is_opening' => (bool) $p->is_opening,
        ];
    }
}
