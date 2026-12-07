<x-crm::app-layout title="{{ ucfirst(__('laravel-crm::lang.quotes')) }}">
    <livewire:crm-quote-show :quote="$quote" />
    <livewire:crm-audit-trail type="quote" :model-id="$quote->external_id" />
</x-crm::app-layout>
