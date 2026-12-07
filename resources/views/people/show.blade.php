<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.people')) }}">
    <livewire:crm-person-show :$person />
    <livewire:crm-audit-trail type="person" :model-id="$person->external_id" />
</x-crm::app-layout>
