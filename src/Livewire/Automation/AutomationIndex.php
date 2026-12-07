<?php

namespace VentureDrake\LaravelCrm\Livewire\Automation;

use Illuminate\Support\Str;
use Livewire\Component;
use Mary\Traits\Toast;
use VentureDrake\LaravelCrm\Models\AutomationRule;

/** Pengaturan otomasi: bagi lead bergiliran, tugas follow-up, pengingat lead/invoice. */
class AutomationIndex extends Component
{
    use Toast;

    public bool $showForm = false;

    public ?int $ruleId = null;

    public string $name = '';

    public string $type = 'lead_round_robin';

    public bool $is_active = true;

    public array $user_ids = [];

    public string $on = 'lead';

    public $days = 3;

    public string $title = 'Follow up {name}';

    public $repeat_days = 3;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('view crm settings'), 403);
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('edit crm settings');
    }

    public function create(): void
    {
        abort_unless($this->canManage(), 403);

        $this->reset(['ruleId', 'name', 'user_ids']);
        $this->type = 'lead_round_robin';
        $this->is_active = true;
        $this->on = 'lead';
        $this->days = 3;
        $this->title = 'Follow up {name}';
        $this->repeat_days = 3;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        abort_unless($this->canManage(), 403);

        $r = AutomationRule::findOrFail($id);
        $this->ruleId = $r->id;
        $this->name = $r->name;
        $this->type = $r->type;
        $this->is_active = (bool) $r->is_active;
        $this->user_ids = array_map('strval', (array) $r->conf('user_ids', []));
        $this->on = (string) $r->conf('on', 'lead');
        $this->days = $r->conf('days', $r->type === 'follow_up_task' ? 1 : 3);
        $this->title = (string) $r->conf('title', 'Follow up {name}');
        $this->repeat_days = $r->conf('repeat_days', 3);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        abort_unless($this->canManage(), 403);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:'.implode(',', array_keys(AutomationRule::TYPES))],
            'days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'repeat_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'title' => ['nullable', 'string', 'max:200'],
        ]);

        $config = match ($this->type) {
            'lead_round_robin' => ['user_ids' => array_map('intval', $this->user_ids)],
            'follow_up_task' => ['on' => $this->on === 'deal' ? 'deal' : 'lead', 'days' => (int) $this->days, 'title' => $this->title ?: 'Follow up {name}'],
            'stale_lead' => ['days' => max((int) $this->days, 1), 'repeat_days' => max((int) $this->repeat_days, 1)],
            'overdue_invoice' => ['repeat_days' => max((int) $this->repeat_days, 1)],
        };

        if ($this->type === 'lead_round_robin' && count($config['user_ids']) < 1) {
            $this->addError('user_ids', 'Pilih minimal satu anggota tim.');

            return;
        }

        $data = ['name' => $this->name, 'type' => $this->type, 'is_active' => $this->is_active, 'config' => $config];

        if ($this->ruleId) {
            AutomationRule::findOrFail($this->ruleId)->update($data);
        } else {
            AutomationRule::create($data + ['external_id' => (string) Str::uuid(), 'user_created_id' => auth()->id()]);
        }

        $this->showForm = false;
        $this->success('Aturan tersimpan.');
    }

    public function toggle(int $id): void
    {
        abort_unless($this->canManage(), 403);

        $r = AutomationRule::findOrFail($id);
        $r->update(['is_active' => ! $r->is_active]);
    }

    public function delete(int $id): void
    {
        abort_unless($this->canManage(), 403);

        AutomationRule::findOrFail($id)->delete();
        $this->success('Aturan dihapus.');
    }

    public function render()
    {
        $userModel = config('auth.providers.users.model');

        return view('laravel-crm::livewire.automation.automation-index', [
            'rules' => AutomationRule::orderBy('name')->get(),
            'users' => $userModel::where('crm_access', 1)->orderBy('name')->get(['id', 'name']),
            'canManage' => $this->canManage(),
        ]);
    }
}
