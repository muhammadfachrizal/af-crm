<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.organizations')) }}">
    <livewire:crm-organization-show :$organization />
    <livewire:crm-audit-trail type="organization" :model-id="$organization->external_id" />
</x-crm::app-layout>
