<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.leads')) }}">
    <livewire:crm-lead-show :lead="$lead" />
    <livewire:crm-audit-trail type="lead" :model-id="$lead->external_id" />
</x-crm::app-layout>
