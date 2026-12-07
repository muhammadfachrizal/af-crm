<?php

namespace VentureDrake\LaravelCrm\Livewire\Invoices;

use Livewire\Component;
use Mary\Traits\Toast;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\InvoicePayment;
use VentureDrake\LaravelCrm\Services\PaymentService;

/** Panel riwayat pembayaran di halaman invoice: lihat, catat (boleh sebagian), batalkan. */
class InvoicePayments extends Component
{
    use Toast;

    public Invoice $invoice;

    public bool $showForm = false;

    public $amount;

    public $method = 'transfer';

    public $paid_at;

    public $reference;

    public $notes;

    public function mount(Invoice $invoice): void
    {
        $this->invoice = $invoice;
        app(PaymentService::class)->ensureOpening($invoice);
    }

    public function openForm(): void
    {
        $this->authorize('update', $this->invoice);

        $this->amount = round(app(PaymentService::class)->outstanding($this->invoice->fresh()) / 100, 2);
        $this->method = 'transfer';
        $this->paid_at = now()->format('Y-m-d');
        $this->reference = null;
        $this->notes = null;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('update', $this->invoice);

        $data = $this->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:cash,transfer,qris,card,other'],
            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            app(PaymentService::class)->record(
                $this->invoice,
                (float) $data['amount'],
                $data['method'],
                $data['paid_at'] ? \Illuminate\Support\Carbon::parse($data['paid_at']) : null,
                $data['reference'] ?? null,
                $data['notes'] ?? null,
                auth()->id()
            );
        } catch (\DomainException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->invoice->refresh();
        $this->showForm = false;
        $this->success('Pembayaran dicatat.');
        $this->dispatch('refreshInvoice');
    }

    public function void(int $id): void
    {
        $this->authorize('update', $this->invoice);

        $payment = InvoicePayment::where('invoice_id', $this->invoice->id)->findOrFail($id);

        try {
            app(PaymentService::class)->void($payment);
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());

            return;
        }

        $this->invoice->refresh();
        $this->success('Pembayaran dibatalkan.');
        $this->dispatch('refreshInvoice');
    }

    public function render()
    {
        $service = app(PaymentService::class);
        $invoice = $this->invoice->fresh();

        return view('laravel-crm::livewire.invoices.invoice-payments', [
            'payments' => InvoicePayment::where('invoice_id', $invoice->id)->with('user')->orderByDesc('paid_at')->orderByDesc('id')->get(),
            'total' => (int) $invoice->getRawOriginal('total') / 100,
            'paid' => (int) $invoice->getRawOriginal('amount_paid') / 100,
            'outstanding' => $service->outstanding($invoice) / 100,
            'canEdit' => auth()->user()?->can('update', $invoice),
            'methods' => collect(InvoicePayment::METHODS)->except('legacy')->map(fn ($label, $key) => ['id' => $key, 'name' => $label])->values()->all(),
        ]);
    }
}
