<?php

namespace VentureDrake\LaravelCrm\Livewire\Audit;

use Livewire\Component;
use Livewire\WithPagination;
use VentureDrake\LaravelCrm\Models\AuditLog;

/** Audit log seluruh data (admin): siapa mengubah apa, kapan. */
class AuditLogIndex extends Component
{
    use WithPagination;

    public string $type = '';

    public string $event = '';

    public $user_id = '';

    public $from;

    public $to;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('view crm settings'), 403);
    }

    public function updating($name): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $userModel = config('auth.providers.users.model');

        $query = AuditLog::query()->with(['user', 'auditable'])->orderByDesc('id');

        if ($this->type && isset(AuditLog::TYPES[$this->type])) {
            $query->where('auditable_type', (new (AuditLog::TYPES[$this->type]))->getMorphClass());
        }

        if (in_array($this->event, ['created', 'updated', 'deleted', 'restored'], true)) {
            $query->where('event', $this->event);
        }

        if ($this->user_id) {
            $query->where('user_id', (int) $this->user_id);
        }

        if ($this->from) {
            $query->where('created_at', '>=', $this->from.' 00:00:00');
        }

        if ($this->to) {
            $query->where('created_at', '<=', $this->to.' 23:59:59');
        }

        return view('laravel-crm::livewire.audit.audit-log-index', [
            'logs' => $query->paginate(25),
            'types' => collect(AuditLog::TYPES)->map(fn ($class, $key) => ['id' => $key, 'name' => ucfirst($key)])->values()->all(),
            'users' => $userModel::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
