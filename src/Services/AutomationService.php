<?php

namespace VentureDrake\LaravelCrm\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\AutomationLog;
use VentureDrake\LaravelCrm\Models\AutomationRule;
use VentureDrake\LaravelCrm\Models\Deal;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Models\Lead;
use VentureDrake\LaravelCrm\Support\CurrentTenant;
use VentureDrake\LaravelCrm\Support\Notifier;

/**
 * Otomasi: (1) reaksi saat lead/deal dibuat (round-robin, tugas follow-up),
 * (2) pengecekan terjadwal (lead tidak tersentuh, invoice jatuh tempo). Kegagalan tidak pernah mengganggu proses utama.
 */
class AutomationService
{
    // ------------------------------------------------------------ saat data dibuat

    public function onCreated(Model $model): void
    {
        try {
            $kind = $model instanceof Lead ? 'lead' : ($model instanceof Deal ? 'deal' : null);

            if (! $kind) {
                return;
            }

            $rules = AutomationRule::where('is_active', true)->whereIn('type', ['lead_round_robin', 'follow_up_task'])->get();

            foreach ($rules as $rule) {
                if ($rule->type === 'lead_round_robin' && $kind === 'lead') {
                    $this->roundRobin($rule, $model);
                } elseif ($rule->type === 'follow_up_task' && $rule->conf('on', 'lead') === $kind) {
                    $this->followUpTask($rule, $model, $kind);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[laravel-crm] Otomasi gagal: '.$e->getMessage());
        }
    }

    protected function roundRobin(AutomationRule $rule, Lead $lead): void
    {
        if ($lead->user_owner_id) {
            return; // sudah punya pemilik
        }

        $pool = array_values(array_unique(array_map('intval', (array) $rule->conf('user_ids', []))));
        $userModel = config('auth.providers.users.model');

        $eligible = $pool ? $userModel::whereIn('id', $pool)->where('crm_access', 1)->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all() : [];

        if (! $eligible) {
            return;
        }

        $next = DB::transaction(function () use ($rule, $eligible) {
            $fresh = AutomationRule::whereKey($rule->id)->lockForUpdate()->first();
            $last = (int) (($fresh->state ?? [])['last_user_id'] ?? 0);
            $next = collect($eligible)->first(fn ($id) => $id > $last) ?? $eligible[0];

            $fresh->forceFill(['state' => ['last_user_id' => $next], 'last_run_at' => now()])->save();

            return $next;
        });

        $lead->forceFill(['user_owner_id' => $next, 'user_assigned_id' => $lead->user_assigned_id ?: $next])->save();

        Notifier::send([$next], 'Lead baru untuk kamu', (string) $lead->title, 'lead', ['id' => (string) $lead->external_id]);
    }

    protected function followUpTask(AutomationRule $rule, Model $model, string $kind): void
    {
        $ownerId = $model->user_owner_id ?: null;

        if (! $ownerId) {
            return;
        }

        $days = max((int) $rule->conf('days', 1), 0);
        $name = str_replace('{name}', (string) ($model->title ?? ''), (string) $rule->conf('title', 'Follow up {name}'));

        $model->tasks()->create([
            'external_id' => (string) Str::uuid(),
            'name' => trim($name),
            'description' => 'Dibuat otomatis oleh aturan: '.$rule->name,
            'due_at' => now()->addDays($days)->setTime(9, 0),
            'user_owner_id' => $ownerId,
            'user_assigned_id' => $ownerId,
            'user_created_id' => $ownerId,
        ]);

        $rule->forceFill(['last_run_at' => now()])->saveQuietly();
    }

    // ------------------------------------------------------------ terjadwal

    /**
     * Jalankan aturan terjadwal untuk semua tenant.
     *
     * @return array<string,int> jumlah pengingat per aturan
     */
    public function runScheduled(): array
    {
        $result = [];

        $rules = CurrentTenant::withoutTenancy(
            fn () => AutomationRule::withoutGlobalScopes()->where('is_active', true)->whereIn('type', ['stale_lead', 'overdue_invoice'])->get()
        );

        foreach ($rules as $rule) {
            try {
                $count = CurrentTenant::runAs($rule->tenant_id, fn () => match ($rule->type) {
                    'stale_lead' => $this->staleLeads($rule),
                    'overdue_invoice' => $this->overdueInvoices($rule),
                    default => 0,
                });

                $rule->forceFill(['last_run_at' => now()])->saveQuietly();
                $result[$rule->name.' (#'.$rule->id.')'] = $count;
            } catch (\Throwable $e) {
                Log::warning("[laravel-crm] Aturan otomasi #{$rule->id} gagal: ".$e->getMessage());
            }
        }

        return $result;
    }

    protected function staleLeads(AutomationRule $rule): int
    {
        $days = max((int) $rule->conf('days', 3), 1);

        $leads = Lead::whereNull('converted_at')
            ->whereNotNull('user_owner_id')
            ->where('updated_at', '<', now()->subDays($days))
            ->limit(500)
            ->get();

        $sent = 0;

        foreach ($leads as $lead) {
            if ($this->alreadyReminded($rule, $lead)) {
                continue;
            }

            Notifier::send([(int) $lead->user_owner_id], 'Lead belum ditindaklanjuti', "{$lead->title}: tidak ada perubahan {$days} hari.", 'lead', ['id' => (string) $lead->external_id]);
            $this->remember($rule, $lead);
            $sent++;
        }

        return $sent;
    }

    protected function overdueInvoices(AutomationRule $rule): int
    {
        $invoices = Invoice::whereNull('fully_paid_at')
            ->whereNotNull('user_owner_id')
            ->whereNotNull('due_date')
            ->where('due_date', '<', now()->startOfDay())
            ->whereRaw(PaymentService::OUTSTANDING_SQL.' > 0')
            ->limit(500)
            ->get();

        $sent = 0;

        foreach ($invoices as $invoice) {
            if ($this->alreadyReminded($rule, $invoice)) {
                continue;
            }

            $days = (int) $invoice->due_date->copy()->startOfDay()->diffInDays(now()->startOfDay());
            Notifier::send([(int) $invoice->user_owner_id], 'Invoice lewat jatuh tempo', "{$invoice->invoice_id}: terlambat {$days} hari.", 'invoice', ['id' => (string) $invoice->external_id]);
            $this->remember($rule, $invoice);
            $sent++;
        }

        return $sent;
    }

    protected function alreadyReminded(AutomationRule $rule, Model $subject): bool
    {
        $repeat = max((int) $rule->conf('repeat_days', 3), 1);

        return AutomationLog::where('automation_rule_id', $rule->id)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('created_at', '>', now()->subDays($repeat))
            ->exists();
    }

    protected function remember(AutomationRule $rule, Model $subject): void
    {
        AutomationLog::create([
            'automation_rule_id' => $rule->id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $rule->type,
            'created_at' => now(),
        ]);
    }
}
