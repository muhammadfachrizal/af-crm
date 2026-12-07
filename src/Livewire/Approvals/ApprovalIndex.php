<?php

namespace VentureDrake\LaravelCrm\Livewire\Approvals;

use Illuminate\Support\Str;
use Livewire\Component;
use Mary\Traits\Toast;
use VentureDrake\LaravelCrm\Models\Approval;
use VentureDrake\LaravelCrm\Models\ApprovalRule;
use VentureDrake\LaravelCrm\Services\ApprovalService;

/** Persetujuan diskon: daftar permintaan (setujui / tolak) dan aturan batas diskon. */
class ApprovalIndex extends Component
{
    use Toast;

    public string $tab = 'pending'; // pending | mine | all

    public bool $showDecision = false;

    public ?int $decisionId = null;

    public string $decisionNote = '';

    // --- aturan ---
    public bool $showRule = false;

    public ?int $ruleId = null;

    public string $ruleName = '';

    public array $ruleTypes = ['quote', 'invoice'];

    public $ruleThreshold = 10;

    public string $approverMode = 'permission'; // permission | role | user

    public $approverRole = '';

    public $approverUserId = '';

    public bool $ruleActive = true;

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('edit crm settings');
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['pending', 'mine', 'all'], true) ? $tab : 'pending';
    }

    // ----------------------------------------------------------- keputusan

    public function openDecision(int $id): void
    {
        $this->decisionId = $id;
        $this->decisionNote = '';
        $this->showDecision = true;
    }

    public function decide(bool $approve): void
    {
        $approval = Approval::findOrFail($this->decisionId);

        try {
            app(ApprovalService::class)->decide($approval, auth()->user(), $approve, $this->decisionNote ?: null);
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());

            return;
        }

        $this->showDecision = false;
        $this->success($approve ? 'Disetujui.' : 'Ditolak.');
    }

    // --------------------------------------------------------------- aturan

    public function createRule(): void
    {
        abort_unless($this->canManage(), 403);

        $this->reset(['ruleId', 'ruleName', 'approverRole', 'approverUserId']);
        $this->ruleTypes = ['quote', 'invoice'];
        $this->ruleThreshold = 10;
        $this->approverMode = 'permission';
        $this->ruleActive = true;
        $this->resetValidation();
        $this->showRule = true;
    }

    public function editRule(int $id): void
    {
        abort_unless($this->canManage(), 403);

        $r = ApprovalRule::findOrFail($id);
        $this->ruleId = $r->id;
        $this->ruleName = $r->name;
        $this->ruleTypes = (array) $r->document_types;
        $this->ruleThreshold = $r->threshold_percent;
        $this->approverMode = $r->approver_user_id ? 'user' : ($r->approver_role ? 'role' : 'permission');
        $this->approverRole = (string) $r->approver_role;
        $this->approverUserId = (string) $r->approver_user_id;
        $this->ruleActive = (bool) $r->is_active;
        $this->resetValidation();
        $this->showRule = true;
    }

    public function saveRule(): void
    {
        abort_unless($this->canManage(), 403);

        $this->validate([
            'ruleName' => ['required', 'string', 'max:120'],
            'ruleTypes' => ['required', 'array', 'min:1'],
            'ruleThreshold' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);

        $data = [
            'name' => $this->ruleName,
            'document_types' => array_values(array_intersect($this->ruleTypes, array_keys(ApprovalRule::DOCUMENT_TYPES))),
            'threshold_percent' => (float) $this->ruleThreshold,
            'approver_user_id' => $this->approverMode === 'user' && $this->approverUserId ? (int) $this->approverUserId : null,
            'approver_role' => $this->approverMode === 'role' && $this->approverRole ? $this->approverRole : null,
            'is_active' => $this->ruleActive,
        ];

        if ($this->ruleId) {
            ApprovalRule::findOrFail($this->ruleId)->update($data);
        } else {
            ApprovalRule::create($data + ['external_id' => (string) Str::uuid()]);
        }

        $this->showRule = false;
        $this->success('Aturan tersimpan.');
    }

    public function deleteRule(int $id): void
    {
        abort_unless($this->canManage(), 403);

        ApprovalRule::findOrFail($id)->delete();
        $this->success('Aturan dihapus.');
    }

    public function render()
    {
        $service = app(ApprovalService::class);
        $user = auth()->user();
        $userModel = config('auth.providers.users.model');

        $items = Approval::query()->with(['rule', 'requester', 'decider', 'approvable'])->orderByDesc('id')->limit(100)->get();

        $items = match ($this->tab) {
            'mine' => $items->where('requested_by', $user->id)->values(),
            'all' => $items->filter(fn ($a) => $a->requested_by === $user->id || ($a->rule && in_array((int) $user->id, $service->approverIds($a->rule), true)))->values(),
            default => $items->filter(fn ($a) => $service->canDecide($a, $user))->values(),
        };

        $roleModel = config('permission.models.role');

        return view('laravel-crm::livewire.approvals.approval-index', [
            'items' => $items,
            'service' => $service,
            'rules' => $this->canManage() ? ApprovalRule::orderBy('threshold_percent')->get() : collect(),
            'canManage' => $this->canManage(),
            'roles' => $this->canManage() ? $roleModel::orderBy('name')->pluck('name')->all() : [],
            'users' => $this->canManage() ? $userModel::where('crm_access', 1)->orderBy('name')->get(['id', 'name']) : collect(),
            'docTypes' => ApprovalRule::DOCUMENT_TYPES,
        ]);
    }
}
