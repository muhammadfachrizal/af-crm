<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.orders')) }}">
    <livewire:crm-order-show :order="$order" />
    <livewire:crm-audit-trail type="order" :model-id="$order->external_id" />
</x-crm::app-layout>
