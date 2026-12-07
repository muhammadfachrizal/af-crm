<?php

namespace VentureDrake\LaravelCrm\Livewire\Finance;

use Livewire\Component;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Services\PaymentService;

/** Laporan piutang (aging): berapa yang belum dibayar, siapa, dan sudah berapa hari lewat jatuh tempo. */
class Receivables extends Component
{
    public bool $mine = false;

    public string $bucket = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('viewAny', Invoice::class), 403);
    }

    public function setBucket(string $key): void
    {
        $this->bucket = $this->bucket === $key ? '' : $key;
    }

    public function render()
    {
        $report = app(PaymentService::class)->receivables($this->mine ? auth()->id() : null, 500);

        $invoices = collect($report['invoices'])
            ->when($this->bucket !== '', fn ($c) => $c->where('bucket', $this->bucket))
            ->values();

        return view('laravel-crm::livewire.finance.receivables', [
            'report' => $report,
            'invoices' => $invoices,
        ]);
    }
}
