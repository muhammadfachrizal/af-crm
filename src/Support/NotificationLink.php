<?php

namespace VentureDrake\LaravelCrm\Support;

use VentureDrake\LaravelCrm\Models\ChatConversation;
use VentureDrake\LaravelCrm\Models\Deal;
use VentureDrake\LaravelCrm\Models\InAppNotification;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\Lead;
use VentureDrake\LaravelCrm\Models\Order;
use VentureDrake\LaravelCrm\Models\Quote;

/** Tujuan halaman web ketika sebuah notifikasi diklik (chat, panggilan, persetujuan, lead, invoice, dst). */
class NotificationLink
{
    public static function url(InAppNotification $n): ?string
    {
        $data = (array) ($n->data ?? []);
        $id = (string) ($data['id'] ?? '');

        try {
            switch ($n->type) {
                case 'team_chat':
                    return url(route('laravel-crm.team-chat.index', $id !== '' ? ['thread' => $id] : []));

                case 'call':
                    $thread = (string) ($data['thread'] ?? '');

                    return url(route('laravel-crm.team-chat.index', $thread !== '' ? ['thread' => $thread] : []));

                case 'chat':
                    $conversation = $id !== '' ? ChatConversation::where('external_id', $id)->first() : null;

                    return $conversation ? url(route('laravel-crm.chat.show', $conversation)) : url(route('laravel-crm.chat.index'));

                case 'approval':
                    return url(route('laravel-crm.approvals.index'));

                case 'commission':
                    return url(route('laravel-crm.commissions.index'));

                case 'lead':
                case 'deal':
                case 'quote':
                case 'order':
                case 'invoice':
                    $class = ['lead' => Lead::class, 'deal' => Deal::class, 'quote' => Quote::class, 'order' => Order::class, 'invoice' => Invoice::class][$n->type];
                    $model = $id !== '' ? $class::where('external_id', $id)->first() : null;

                    return $model ? url(route("laravel-crm.{$n->type}s.show", $model->id)) : null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }
}
