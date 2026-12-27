<?php

use Illuminate\Support\Facades\Route;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\AuthController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\ApprovalController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\AuditLogController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\CallController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\ChatConversationController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\TeamChatController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\CommissionController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\InvoicePaymentController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\ReceivableController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\RealtimeController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\DealController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\IndustryController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\InvoiceController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\LabelController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\LeadController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\LeadSourceController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\OrderController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\OrganizationController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\OrganizationTypeController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\PersonController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\PipelineStageController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\ProductCategoryController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\ProductController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\QuoteController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\TaxRateController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\TimezoneController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\UserController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\AttendanceController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\VisitController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\DeviceTokenController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\NotificationController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\SalesController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\WorkLocationController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\TaskController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\ActivityController;
use VentureDrake\LaravelCrm\Http\Controllers\Api\V2\DashboardController;

/*
 * Laravel CRM API routes (v2).
 *
 * This file is loaded by LaravelCrmServiceProvider::registerRoutes() under
 * the `crm/api/v2` prefix with the `api`, `laravel-crm.api.json`, and
 * `throttle:laravel-crm-api` middleware applied. Authenticated routes layer
 * `auth:sanctum`, `crm-api`, and `laravel-crm.api.team` on top.
 */

Route::post('auth/token', [AuthController::class, 'issueToken'])
    ->middleware('throttle:6,1')
    ->name('laravel-crm.api.v2.auth.token.issue');

Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);

Route::middleware(['auth:sanctum', 'crm-api', 'laravel-crm.api.team', 'laravel-crm.tenant'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])
        ->name('laravel-crm.api.v2.auth.me');

    Route::delete('auth/token', [AuthController::class, 'revokeToken'])
        ->name('laravel-crm.api.v2.auth.token.revoke');

    Route::put('/auth/password', [AuthController::class, 'changePassword']);

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/tasks', [TaskController::class, 'index']);
    Route::get('/tasks/{task}', [TaskController::class, 'show']);
    Route::post('/tasks', [TaskController::class, 'store']);
    Route::put('/tasks/{task}', [TaskController::class, 'update']);
    Route::post('/tasks/{task}/complete', [TaskController::class, 'complete']);
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);

    Route::get('/activities', [ActivityController::class, 'index']);
    Route::post('/activities', [ActivityController::class, 'store']);

    Route::apiResource('leads', LeadController::class)
        ->names('laravel-crm.api.v2.leads')
        ->scoped(['lead' => 'external_id']);

    Route::post('leads/{lead:external_id}/convert', [LeadController::class, 'convert'])
        ->name('laravel-crm.api.v2.leads.convert');

    Route::apiResource('work-locations', WorkLocationController::class)
        ->except(['show'])
        ->parameters(['work-locations' => 'id'])
        ->names('laravel-crm.api.v2.work-locations');

    Route::get('attendances/schedule', [AttendanceController::class, 'schedule'])
        ->name('laravel-crm.api.v2.attendances.schedule');

    Route::get('sales/products', [SalesController::class, 'lookup'])->name('laravel-crm.api.v2.sales.products');
    Route::get('sales/summary', [SalesController::class, 'summary'])->name('laravel-crm.api.v2.sales.summary');
    Route::post('sales', [SalesController::class, 'store'])->name('laravel-crm.api.v2.sales.store');
    Route::get('sales/documents/{type}/{id}/pdf', [SalesController::class, 'pdf'])
        ->whereIn('type', ['quote', 'order', 'invoice'])->name('laravel-crm.api.v2.sales.pdf');
    Route::get('sales/documents/{type}/{id}/share', [SalesController::class, 'share'])
        ->whereIn('type', ['quote', 'order', 'invoice'])->name('laravel-crm.api.v2.sales.share');

    Route::get('notifications', [NotificationController::class, 'index'])
        ->name('laravel-crm.api.v2.notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])
        ->name('laravel-crm.api.v2.notifications.read-all');
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])
        ->name('laravel-crm.api.v2.notifications.read');

    Route::get('device-tokens/status', [DeviceTokenController::class, 'status'])
        ->name('laravel-crm.api.v2.device-tokens.status');
    Route::post('device-tokens', [DeviceTokenController::class, 'store'])
        ->name('laravel-crm.api.v2.device-tokens.store');
    Route::delete('device-tokens', [DeviceTokenController::class, 'destroy'])
        ->name('laravel-crm.api.v2.device-tokens.destroy');

    Route::get('attendances/shift', [AttendanceController::class, 'shift'])
        ->name('laravel-crm.api.v2.attendances.shift');

    Route::get('attendances/today', [AttendanceController::class, 'today'])
    ->name('laravel-crm.api.v2.attendances.today');

    Route::apiResource('attendances', AttendanceController::class)
    ->except(['update'])
    ->names('laravel-crm.api.v2.attendances')
    ->scoped(['attendance' => 'external_id']);

    Route::post('visits/{visit:external_id}/checkin', [VisitController::class, 'checkin'])
    ->name('laravel-crm.api.v2.visits.checkin');

    Route::apiResource('visits', VisitController::class)
        ->except(['update'])
        ->names('laravel-crm.api.v2.visits')
        ->scoped(['visit' => 'external_id']);

    Route::apiResource('products', ProductController::class)
        ->names('laravel-crm.api.v2.products')
        ->scoped(['product' => 'external_id']);

    Route::apiResource('organizations', OrganizationController::class)
        ->names('laravel-crm.api.v2.organizations')
        ->scoped(['organization' => 'external_id']);

    Route::apiResource('people', PersonController::class)
        ->parameters(['people' => 'person'])
        ->names('laravel-crm.api.v2.people')
        ->scoped(['person' => 'external_id']);

    Route::apiResource('deals', DealController::class)
        ->names('laravel-crm.api.v2.deals')
        ->scoped(['deal' => 'external_id']);

    Route::post('deals/{deal:external_id}/won', [DealController::class, 'won'])
        ->name('laravel-crm.api.v2.deals.won');
    Route::post('deals/{deal:external_id}/lost', [DealController::class, 'lost'])
        ->name('laravel-crm.api.v2.deals.lost');
    Route::post('deals/{deal:external_id}/reopen', [DealController::class, 'reopen'])
        ->name('laravel-crm.api.v2.deals.reopen');

    Route::apiResource('quotes', QuoteController::class)
        ->names('laravel-crm.api.v2.quotes')
        ->scoped(['quote' => 'external_id']);

    Route::post('quotes/{quote:external_id}/accept', [QuoteController::class, 'accept'])
        ->name('laravel-crm.api.v2.quotes.accept');
    Route::post('quotes/{quote:external_id}/reject', [QuoteController::class, 'reject'])
        ->name('laravel-crm.api.v2.quotes.reject');
    Route::post('quotes/{quote:external_id}/unaccept', [QuoteController::class, 'unaccept'])
        ->name('laravel-crm.api.v2.quotes.unaccept');
    Route::post('quotes/{quote:external_id}/unreject', [QuoteController::class, 'unreject'])
        ->name('laravel-crm.api.v2.quotes.unreject');
    Route::post('quotes/{quote:external_id}/send', [QuoteController::class, 'send'])
        ->name('laravel-crm.api.v2.quotes.send');

    Route::apiResource('orders', OrderController::class)
        ->names('laravel-crm.api.v2.orders')
        ->scoped(['order' => 'external_id']);

    Route::post('orders/{order:external_id}/convert-to-invoice', [OrderController::class, 'convertToInvoice'])
        ->name('laravel-crm.api.v2.orders.convert-to-invoice');

    Route::apiResource('invoices', InvoiceController::class)
        ->names('laravel-crm.api.v2.invoices')
        ->scoped(['invoice' => 'external_id']);

    Route::post('invoices/{invoice:external_id}/pay', [InvoiceController::class, 'pay'])
        ->name('laravel-crm.api.v2.invoices.pay');
    Route::post('invoices/{invoice:external_id}/send', [InvoiceController::class, 'send'])
        ->name('laravel-crm.api.v2.invoices.send');

    // --- Pembayaran & piutang ---
    Route::get('invoices/{invoice:external_id}/payments', [InvoicePaymentController::class, 'index'])->name('laravel-crm.api.v2.invoices.payments.index');
    Route::post('invoices/{invoice:external_id}/payments', [InvoicePaymentController::class, 'store'])->name('laravel-crm.api.v2.invoices.payments.store');
    Route::delete('invoices/{invoice:external_id}/payments/{payment:external_id}', [InvoicePaymentController::class, 'destroy'])->name('laravel-crm.api.v2.invoices.payments.destroy');
    Route::get('receivables', [ReceivableController::class, 'index'])->name('laravel-crm.api.v2.receivables.index');

    // --- Realtime (WebSocket) ---
    Route::get('realtime/config', [RealtimeController::class, 'config'])->name('laravel-crm.api.v2.realtime.config');
    Route::post('realtime/auth', [RealtimeController::class, 'auth'])->name('laravel-crm.api.v2.realtime.auth');

    // --- Chat antar pengguna & panggilan suara ---
    Route::get('team-chat/users', [TeamChatController::class, 'users'])->name('laravel-crm.api.v2.team-chat.users');
    Route::get('team-chat/threads', [TeamChatController::class, 'index'])->name('laravel-crm.api.v2.team-chat.index');
    Route::get('team-chat/unread', [TeamChatController::class, 'unread'])->name('laravel-crm.api.v2.team-chat.unread');
    Route::post('team-chat/direct', [TeamChatController::class, 'direct'])->name('laravel-crm.api.v2.team-chat.direct');
    Route::post('team-chat/groups', [TeamChatController::class, 'group'])->name('laravel-crm.api.v2.team-chat.group');
    Route::get('team-chat/threads/{thread:external_id}', [TeamChatController::class, 'show'])->name('laravel-crm.api.v2.team-chat.show');
    Route::post('team-chat/threads/{thread:external_id}/messages', [TeamChatController::class, 'send'])->name('laravel-crm.api.v2.team-chat.send');
    Route::post('team-chat/threads/{thread:external_id}/attachments', [TeamChatController::class, 'attach'])->name('laravel-crm.api.v2.team-chat.attach');
    Route::get('team-chat/messages/{message:external_id}/file', [TeamChatController::class, 'file'])->name('laravel-crm.api.v2.team-chat.file');
    Route::post('team-chat/threads/{thread:external_id}/read', [TeamChatController::class, 'read'])->name('laravel-crm.api.v2.team-chat.read');
    Route::post('team-chat/threads/{thread:external_id}/leave', [TeamChatController::class, 'leave'])->name('laravel-crm.api.v2.team-chat.leave');
    Route::post('team-chat/threads/{thread:external_id}/members', [TeamChatController::class, 'addMembers'])->name('laravel-crm.api.v2.team-chat.members');

    Route::get('calls/ice', [CallController::class, 'ice'])->name('laravel-crm.api.v2.calls.ice');
    Route::get('calls/poll', [CallController::class, 'poll'])->name('laravel-crm.api.v2.calls.poll');
    Route::post('calls', [CallController::class, 'start'])->name('laravel-crm.api.v2.calls.start');
    Route::post('calls/{call:external_id}/accept', [CallController::class, 'accept'])->name('laravel-crm.api.v2.calls.accept');
    Route::post('calls/{call:external_id}/decline', [CallController::class, 'decline'])->name('laravel-crm.api.v2.calls.decline');
    Route::post('calls/{call:external_id}/end', [CallController::class, 'end'])->name('laravel-crm.api.v2.calls.end');
    Route::post('calls/{call:external_id}/signal', [CallController::class, 'signal'])->name('laravel-crm.api.v2.calls.signal');

    // --- Komisi & performa ---
    Route::get('commissions/me', [CommissionController::class, 'me'])->name('laravel-crm.api.v2.commissions.me');
    Route::get('commissions/leaderboard', [CommissionController::class, 'leaderboard'])->name('laravel-crm.api.v2.commissions.leaderboard');

    // --- Audit trail & persetujuan ---
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('laravel-crm.api.v2.audit-logs.index');
    Route::get('approvals', [ApprovalController::class, 'index'])->name('laravel-crm.api.v2.approvals.index');
    Route::get('approvals/count', [ApprovalController::class, 'count'])->name('laravel-crm.api.v2.approvals.count');
    Route::post('approvals/{approval:external_id}/approve', [ApprovalController::class, 'approve'])->name('laravel-crm.api.v2.approvals.approve');
    Route::post('approvals/{approval:external_id}/reject', [ApprovalController::class, 'reject'])->name('laravel-crm.api.v2.approvals.reject');

    // --- Chat (website + WhatsApp) untuk inbox mobile ---
    Route::get('chats', [ChatConversationController::class, 'index'])->name('laravel-crm.api.v2.chats.index');
    Route::post('chats/start', [ChatConversationController::class, 'start'])->name('laravel-crm.api.v2.chats.start');
    Route::get('chats/unread-count', [ChatConversationController::class, 'unreadCount'])->name('laravel-crm.api.v2.chats.unread-count');
    Route::get('chats/quick-replies', [ChatConversationController::class, 'quickReplies'])->name('laravel-crm.api.v2.chats.quick-replies');
    Route::get('chats/media/{message}', [ChatConversationController::class, 'media'])->name('laravel-crm.api.v2.chats.media');
    Route::get('chats/{chat:external_id}', [ChatConversationController::class, 'show'])->name('laravel-crm.api.v2.chats.show');
    Route::post('chats/{chat:external_id}/messages', [ChatConversationController::class, 'reply'])->name('laravel-crm.api.v2.chats.reply');
    Route::post('chats/{chat:external_id}/read', [ChatConversationController::class, 'read'])->name('laravel-crm.api.v2.chats.read');
    Route::post('chats/{chat:external_id}/close', [ChatConversationController::class, 'close'])->name('laravel-crm.api.v2.chats.close');
    Route::post('chats/{chat:external_id}/reopen', [ChatConversationController::class, 'reopen'])->name('laravel-crm.api.v2.chats.reopen');
    Route::post('chats/{chat:external_id}/assign', [ChatConversationController::class, 'assign'])->name('laravel-crm.api.v2.chats.assign');
    Route::post('chats/{chat:external_id}/convert-to-lead', [ChatConversationController::class, 'convertToLead'])->name('laravel-crm.api.v2.chats.convert-to-lead');

    // --- Read-only lookup lists, dipakai buat isi dropdown/picker di client
    // (mobile app, dsb) yang sebelumnya cuma bisa diisi lewat Livewire web UI. ---
    Route::get('labels', [LabelController::class, 'index'])
        ->name('laravel-crm.api.v2.labels.index');

    Route::get('product-categories', [ProductCategoryController::class, 'index'])
        ->name('laravel-crm.api.v2.product-categories.index');

    Route::get('tax-rates', [TaxRateController::class, 'index'])
        ->name('laravel-crm.api.v2.tax-rates.index');

    Route::get('organization-types', [OrganizationTypeController::class, 'index'])
        ->name('laravel-crm.api.v2.organization-types.index');

    Route::get('industries', [IndustryController::class, 'index'])
        ->name('laravel-crm.api.v2.industries.index');

    Route::get('timezones', [TimezoneController::class, 'index'])
        ->name('laravel-crm.api.v2.timezones.index');

    Route::get('pipeline-stages', [PipelineStageController::class, 'index'])
        ->name('laravel-crm.api.v2.pipeline-stages.index');

    Route::get('lead-sources', [LeadSourceController::class, 'index'])
        ->name('laravel-crm.api.v2.lead-sources.index');

    Route::get('users', [UserController::class, 'index'])
        ->name('laravel-crm.api.v2.users.index');
});
