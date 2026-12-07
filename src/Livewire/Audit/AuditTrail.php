<?php

namespace VentureDrake\LaravelCrm\Livewire\Audit;

use Livewire\Component;
use VentureDrake\LaravelCrm\Models\AuditLog;

/** Panel riwayat perubahan sebuah record (dipasang di halaman detail). */
class AuditTrail extends Component
{
    public string $type;

    public string $modelId;

    public int $limit = 15;

    public function mount(string $type, string $modelId): void
    {
        abort_unless(isset(AuditLog::TYPES[$type]), 404);

        $this->type = $type;
        $this->modelId = $modelId;
    }

    public function more(): void
    {
        $this->limit += 15;
    }

    public function render()
    {
        $class = AuditLog::TYPES[$this->type];
        $subject = $class::where('external_id', $this->modelId)->first();

        $logs = collect();
        $total = 0;

        if ($subject && auth()->user()?->can('view', $subject)) {
            $query = AuditLog::where('auditable_type', $subject->getMorphClass())->where('auditable_id', $subject->getKey());
            $total = (clone $query)->count();
            $logs = $query->with('user')->orderByDesc('id')->limit($this->limit)->get();
        }

        return view('laravel-crm::livewire.audit.audit-trail', ['logs' => $logs, 'total' => $total]);
    }
}
