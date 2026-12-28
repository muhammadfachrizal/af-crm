<x-crm::app-layout title="Chat Pelanggan">
    @include('laravel-crm::layouts.partials.crm-wa')
    <div class="crm-wa">
        <aside class="crm-wa-list"><livewire:crm-chat-index layout="index" /></aside>
        <section class="crm-wa-main"><div class="crm-wa-empty">Pilih percakapan di sebelah kiri.</div></section>
    </div>
</x-crm::app-layout>
