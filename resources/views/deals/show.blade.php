<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.deals')) }}">
    <livewire:crm-deal-show :deal="$deal" />
    <livewire:crm-audit-trail type="deal" :model-id="$deal->external_id" />
</x-crm::app-layout>
