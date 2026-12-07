<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.products')) }}">
    <livewire:crm-product-show :$product />
    <livewire:crm-audit-trail type="product" :model-id="$product->external_id" />
</x-crm::app-layout>
