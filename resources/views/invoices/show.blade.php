<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.invoices')) }}">
    <livewire:crm-invoice-show :$invoice />
    <livewire:crm-invoice-payments :invoice="$invoice" />
    <livewire:crm-audit-trail type="invoice" :model-id="$invoice->external_id" />
</x-crm::app-layout>
