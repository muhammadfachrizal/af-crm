<?php

namespace VentureDrake\LaravelCrm\Livewire\Chat;

use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Mary\Traits\Toast;
use Ramsey\Uuid\Uuid;
use VentureDrake\LaravelCrm\Models\ChatConversation;
use VentureDrake\LaravelCrm\Models\ChatQuickReply;
use VentureDrake\LaravelCrm\Models\Lead;
use VentureDrake\LaravelCrm\Models\Person;
use VentureDrake\LaravelCrm\Services\ChatService;

class ChatShow extends Component
{
    use Toast;

    public ChatConversation $conversation;

    public string $body = '';

    public int $pageViewPage = 1;

    public string $quickTitle = '';

    public string $quickBody = '';

    private const PAGE_VIEW_PER_PAGE = 10;

    public function mount(ChatConversation $conversation): void
    {
        $this->conversation = $conversation;
        app(ChatService::class)->markRead($conversation, 'visitor');
    }

    public function getListeners(): array
    {
        return [
            'echo:'.$this->conversation->channelName().',.chat.message' => 'onIncomingMessage',
        ];
    }

    public function onIncomingMessage(): void {}

    public function send(): void
    {
        $this->validate(['body' => 'required|string|max:5000']);

        try {
            app(ChatService::class)->sendAgentMessage(
                $this->conversation,
                auth()->id(),
                $this->body
            );
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return;
        }

        $this->body = '';
        $this->success(ucfirst(trans('laravel-crm::lang.message_sent')));
    }

    public function useQuickReply(int $id): void
    {
        if ($reply = ChatQuickReply::find($id)) {
            $this->body = trim($this->body."\n".$reply->body);
        }
    }

    public function saveQuickReply(): void
    {
        $this->authorize('reply', $this->conversation);
        $this->validate(['quickTitle' => 'required|string|max:80', 'quickBody' => 'required|string|max:2000']);

        ChatQuickReply::create(['title' => $this->quickTitle, 'body' => $this->quickBody, 'user_created_id' => auth()->id()]);
        $this->reset('quickTitle', 'quickBody');
    }

    public function deleteQuickReply(int $id): void
    {
        $this->authorize('reply', $this->conversation);
        ChatQuickReply::find($id)?->delete();
    }

    public function close(): void
    {
        app(ChatService::class)->close($this->conversation);
        $this->success(ucfirst(trans('laravel-crm::lang.chat_closed')));
    }

    public function convertToLead(): void
    {
        // Prevent double-conversion
        if ($this->conversation->lead_id) {
            $this->warning(ucfirst(trans('laravel-crm::lang.chat_already_converted')));

            return;
        }

        $lead = app(ChatService::class)->convertToLead($this->conversation, (int) auth()->id())['lead'];

        $this->success(
            ucfirst(trans('laravel-crm::lang.chat_converted_to_lead')),
            redirectTo: route('laravel-crm.leads.show', $lead)
        );
    }

    public function pageViewPrev(): void
    {
        if ($this->pageViewPage > 1) {
            $this->pageViewPage--;
        }
    }

    public function pageViewNext(int $totalPages): void
    {
        if ($this->pageViewPage < $totalPages) {
            $this->pageViewPage++;
        }
    }

    public function render()
    {
        // Re-mark visitor messages as read on every render (covers wire:poll updates)
        app(ChatService::class)->markRead($this->conversation, 'visitor');

        $visitor = $this->conversation->visitor?->fresh();

        // Page views table is added in a later migration; guard against hosts
        // that have not yet published/run the migration.
        $pageViewsTableExists = Schema::hasTable(config('laravel-crm.db_table_prefix').'chat_visitor_page_views');

        $pageViewsQuery = ($visitor && $pageViewsTableExists) ? $visitor->pageViews() : null;
        $totalPageViews = $pageViewsQuery ? $pageViewsQuery->count() : 0;
        $totalPages = (int) ceil($totalPageViews / self::PAGE_VIEW_PER_PAGE) ?: 1;

        if ($this->pageViewPage > $totalPages) {
            $this->pageViewPage = $totalPages;
        }

        $pageViews = $pageViewsQuery
            ? $pageViewsQuery
                ->offset(($this->pageViewPage - 1) * self::PAGE_VIEW_PER_PAGE)
                ->limit(self::PAGE_VIEW_PER_PAGE)
                ->get()
            : collect();

        return view('laravel-crm::livewire.chat.chat-show', [
            'messages' => $this->conversation->messages()->get(),
            'pageViews' => $pageViews,
            'quickReplies' => Schema::hasTable((new ChatQuickReply)->getTable()) ? ChatQuickReply::orderBy('title')->get() : null,
            'pageViewPage' => $this->pageViewPage,
            'pageViewTotal' => $totalPages,
            'unreadCount' => $this->conversation->unreadForAgents(),
        ]);
    }
}
