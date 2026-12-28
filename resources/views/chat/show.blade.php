<x-crm::app-layout title="Chat Pelanggan">
    @include('laravel-crm::layouts.partials.crm-wa')
    <div class="crm-wa has-active">
        <aside class="crm-wa-list"><livewire:crm-chat-index layout="index" :active="$conversation->id" /></aside>
        <section class="crm-wa-main"><livewire:crm-chat-show :conversation="$conversation" /></section>
    </div>
</x-crm::app-layout>
