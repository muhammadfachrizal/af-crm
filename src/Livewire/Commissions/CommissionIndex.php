<?php

namespace VentureDrake\LaravelCrm\Livewire\Commissions;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Livewire\Component;
use Mary\Traits\Toast;
use VentureDrake\LaravelCrm\Models\CommissionAssignment;
use VentureDrake\LaravelCrm\Models\CommissionEntry;
use VentureDrake\LaravelCrm\Models\CommissionPayout;
use VentureDrake\LaravelCrm\Models\CommissionPlan;
use VentureDrake\LaravelCrm\Models\SalesTarget;
use VentureDrake\LaravelCrm\Services\CommissionService;

/** Komisi & performa: komisi saya, peringkat, dan (pengelola) buku komisi, payout, skema, target. */
class CommissionIndex extends Component
{
    use Toast;

    public string $tab = 'mine'; // mine | ranking | entries | payouts | plans | targets

    public string $period;

    public $filterUser = '';

    // --- skema ---
    public bool $showPlan = false;

    public ?int $planId = null;

    public string $planName = '';

    public string $basis = 'invoice_paid';

    public string $calc = 'percent';

    public $rate = 5;

    public string $tiersText = '';

    public bool $exclTax = true;

    public $startsAt;

    public bool $planActive = true;

    public array $planUsers = [];

    // --- target ---
    public array $targets = [];

    // --- payout ---
    public $payTo;

    public bool $showPay = false;

    public ?int $payId = null;

    public string $payReference = '';

    public function mount(): void
    {
        $this->period = now()->format('Y-m');
        $this->payTo = now()->endOfMonth()->toDateString();
        $this->loadTargets();
    }

    protected function manage(): bool
    {
        return (bool) auth()->user()?->can('edit crm settings');
    }

    public function setTab(string $tab): void
    {
        $allowed = $this->manage() ? ['mine', 'ranking', 'entries', 'payouts', 'plans', 'targets'] : ['mine', 'ranking'];
        $this->tab = in_array($tab, $allowed, true) ? $tab : 'mine';
    }

    public function updatedPeriod(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $this->period)) {
            $this->period = now()->format('Y-m');
        }

        $this->loadTargets();
    }

    // ------------------------------------------------------------------ skema

    public function createPlan(): void
    {
        abort_unless($this->manage(), 403);

        $this->reset(['planId', 'planName', 'tiersText', 'planUsers']);
        $this->basis = 'invoice_paid';
        $this->calc = 'percent';
        $this->rate = 5;
        $this->exclTax = true;
        $this->startsAt = now()->toDateString();
        $this->planActive = true;
        $this->resetValidation();
        $this->showPlan = true;
    }

    public function editPlan(int $id): void
    {
        abort_unless($this->manage(), 403);

        $p = CommissionPlan::findOrFail($id);
        $this->planId = $p->id;
        $this->planName = $p->name;
        $this->basis = $p->basis;
        $this->calc = $p->calc;
        $this->rate = $p->rate;
        $this->tiersText = collect($p->tiers ?? [])->map(fn ($t) => ($t['from'] ?? 0).'|'.($t['rate'] ?? 0))->implode("\n");
        $this->exclTax = (bool) $p->excl_tax;
        $this->startsAt = $p->starts_at?->toDateString();
        $this->planActive = (bool) $p->is_active;
        $this->planUsers = CommissionAssignment::where('commission_plan_id', $p->id)->pluck('user_id')->map(fn ($i) => (string) $i)->all();
        $this->resetValidation();
        $this->showPlan = true;
    }

    public function savePlan(): void
    {
        abort_unless($this->manage(), 403);

        $this->validate([
            'planName' => ['required', 'string', 'max:120'],
            'basis' => ['required', 'in:invoice_paid,payment'],
            'calc' => ['required', 'in:percent,tiered'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'startsAt' => ['nullable', 'date'],
        ]);

        $tiers = [];

        if ($this->calc === 'tiered') {
            foreach (preg_split('/\R/', trim($this->tiersText)) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                $parts = array_map('trim', explode('|', $line));

                if (count($parts) !== 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])) {
                    $this->addError('tiersText', 'Format tiap baris: "batas awal|persen", mis. 50000000|3');

                    return;
                }

                $tiers[] = ['from' => (float) $parts[0], 'rate' => (float) $parts[1]];
            }

            if (! $tiers) {
                $this->addError('tiersText', 'Isi minimal satu tingkat.');

                return;
            }
        }

        $data = [
            'name' => $this->planName,
            'basis' => $this->basis,
            'calc' => $this->calc,
            'rate' => $this->calc === 'percent' ? (float) $this->rate : 0,
            'tiers' => $this->calc === 'tiered' ? $tiers : null,
            'excl_tax' => $this->exclTax,
            'starts_at' => $this->startsAt ?: null,
            'is_active' => $this->planActive,
        ];

        $plan = $this->planId
            ? tap(CommissionPlan::findOrFail($this->planId))->update($data)
            : CommissionPlan::create($data + ['external_id' => (string) Str::uuid()]);

        $selected = array_map('intval', $this->planUsers);
        CommissionAssignment::where('commission_plan_id', $plan->id)->whereNotIn('user_id', $selected ?: [0])->delete();

        foreach ($selected as $uid) {
            CommissionAssignment::updateOrCreate(['user_id' => $uid], ['commission_plan_id' => $plan->id]);
        }

        $this->showPlan = false;
        $this->success('Skema tersimpan.');
    }

    public function deletePlan(int $id): void
    {
        abort_unless($this->manage(), 403);

        CommissionAssignment::where('commission_plan_id', $id)->delete();
        CommissionPlan::findOrFail($id)->delete();
        $this->success('Skema dihapus. Komisi yang sudah tercatat tetap ada.');
    }

    // ----------------------------------------------------------------- target

    protected function loadTargets(): void
    {
        $this->targets = SalesTarget::where('period', $this->period)->pluck('amount', 'user_id')
            ->map(fn ($a) => (string) round($a / 100, 2))->all();
    }

    public function saveTargets(): void
    {
        abort_unless($this->manage(), 403);

        foreach ($this->targets as $uid => $amount) {
            $cents = (int) round(((float) $amount) * 100);

            if ($cents > 0) {
                SalesTarget::updateOrCreate(['user_id' => (int) $uid, 'period' => $this->period], ['amount' => $cents]);
            } else {
                SalesTarget::where('user_id', (int) $uid)->where('period', $this->period)->delete();
            }
        }

        $this->success('Target '.$this->period.' tersimpan.');
    }

    // ----------------------------------------------------------------- payout

    public function generate(CommissionService $service): void
    {
        abort_unless($this->manage(), 403);

        $r = $service->generatePayouts(Carbon::parse($this->payTo)->startOfMonth(), Carbon::parse($this->payTo), null, auth()->id());
        $this->success("{$r['created']} draf payout dibuat".($r['skipped'] ? ", {$r['skipped']} agen dilewati (saldo belum positif)" : '').'.');
    }

    public function approve(int $id, CommissionService $service): void
    {
        abort_unless($this->manage(), 403);

        try {
            $service->approve(CommissionPayout::findOrFail($id), auth()->id());
            $this->success('Payout disetujui.');
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());
        }
    }

    public function openPay(int $id): void
    {
        abort_unless($this->manage(), 403);

        $this->payId = $id;
        $this->payReference = '';
        $this->showPay = true;
    }

    public function markPaid(CommissionService $service): void
    {
        abort_unless($this->manage(), 403);

        try {
            $service->markPaid(CommissionPayout::findOrFail($this->payId), $this->payReference);
            $this->showPay = false;
            $this->success('Ditandai sudah dibayar.');
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());
        }
    }

    public function deleteDraft(int $id, CommissionService $service): void
    {
        abort_unless($this->manage(), 403);

        try {
            $service->deleteDraft(CommissionPayout::findOrFail($id));
            $this->success('Draf dihapus.');
        } catch (\DomainException $e) {
            $this->warning($e->getMessage());
        }
    }

    // ----------------------------------------------------------------- tampilan

    public function render(CommissionService $service)
    {
        $userModel = config('auth.providers.users.model');
        $me = auth()->id();
        $manage = $this->manage();

        $data = ['manage' => $manage];

        if ($this->tab === 'mine') {
            $data['summary'] = $service->summary($me, $this->period);
            $data['myEntries'] = CommissionEntry::where('user_id', $me)->where('period', $this->period)->with('invoice')->orderByDesc('id')->limit(100)->get();
            $data['myPayouts'] = CommissionPayout::where('user_id', $me)->orderByDesc('id')->limit(12)->get();
        } elseif ($this->tab === 'ranking') {
            $data['rows'] = collect($service->leaderboard($this->period));
        } elseif ($manage && $this->tab === 'entries') {
            $q = CommissionEntry::where('period', $this->period)->with(['user', 'invoice'])->orderByDesc('id');
            $data['entries'] = $this->filterUser ? $q->where('user_id', (int) $this->filterUser)->limit(300)->get() : $q->limit(300)->get();
        } elseif ($manage && $this->tab === 'payouts') {
            $data['payouts'] = CommissionPayout::with('user')->orderByDesc('id')->limit(100)->get();
            $data['openTotal'] = (int) CommissionEntry::whereNull('commission_payout_id')->sum('amount');
        } elseif ($manage && $this->tab === 'plans') {
            $data['plans'] = CommissionPlan::withCount('assignments')->orderBy('name')->get();
        }

        $data['users'] = $manage ? $userModel::where('crm_access', 1)->orderBy('name')->get(['id', 'name']) : collect();

        return view('laravel-crm::livewire.commissions.commission-index', $data);
    }
}
