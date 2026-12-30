<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\DB;
use VentureDrake\LaravelCrm\Models\Deal;
use VentureDrake\LaravelCrm\Models\Lead;
use VentureDrake\LaravelCrm\Models\Organization;
use VentureDrake\LaravelCrm\Models\Person;
use VentureDrake\LaravelCrm\Models\Pipeline;
use VentureDrake\LaravelCrm\Models\Product;
use VentureDrake\LaravelCrm\Models\Task;

/** Data contoh per tenant. Semua baris dicatat di crm_sample_records agar bisa dihapus. */
class SampleData
{
    public function exists(int $tenantId): bool
    {
        return DB::table('crm_sample_records')->where('tenant_id', $tenantId)->exists();
    }

    public function create(int $tenantId, ?int $ownerId): void
    {
        if ($this->exists($tenantId)) {
            return;
        }

        CurrentTenant::runAs($tenantId, fn () => DB::transaction(function () use ($tenantId, $ownerId) {
            $track = function ($model) use ($tenantId) {
                DB::table('crm_sample_records')->insert(['tenant_id' => $tenantId, 'table_name' => $model->getTable(), 'row_id' => $model->getKey()]);

                return $model;
            };

            foreach ([['Paket CRM Basic', 'CRM-BSC', 250000], ['Paket CRM Pro', 'CRM-PRO', 750000], ['Jasa Implementasi', 'IMP-01', 5000000], ['Pelatihan 1 Hari', 'TRN-01', 2500000]] as [$name, $code, $price]) {
                $product = $track(Product::create(['name' => $name, 'code' => $code, 'active' => true, 'user_owner_id' => $ownerId]));
                $track($product->productPrices()->create(['external_id' => (string) \Illuminate\Support\Str::uuid(), 'unit_price' => $price, 'currency' => 'IDR']));
            }

            $contacts = [
                ['PT Maju Bersama', 'Budi', 'Santoso', 'Implementasi CRM tim sales', 45000000],
                ['CV Sinar Abadi', 'Siti', 'Rahmawati', 'Langganan CRM Pro 1 tahun', 9000000],
                ['PT Nusantara Digital', 'Andi', 'Wijaya', 'Pelatihan tim marketing', 7500000],
                ['Toko Berkah Jaya', 'Dewi', 'Lestari', 'Paket CRM untuk 3 cabang', 18000000],
                ['PT Karya Mandiri', 'Rudi', 'Hartono', 'Integrasi WhatsApp', 12000000],
            ];

            $pipeline = fn (string $model) => Pipeline::where('model', $model)->first();
            $dealPipeline = $pipeline(Deal::class);
            $leadPipeline = $pipeline(Lead::class);
            $dealStages = $dealPipeline?->pipelineStages()->orderBy('id')->get() ?? collect();
            $leadStages = $leadPipeline?->pipelineStages()->orderBy('id')->get() ?? collect();

            foreach ($contacts as $i => [$company, $first, $last, $title, $amount]) {
                $org = $track(Organization::create(['name' => $company, 'user_owner_id' => $ownerId]));
                $person = $track(Person::create(['first_name' => $first, 'last_name' => $last, 'organization_id' => $org->id, 'user_owner_id' => $ownerId]));

                $common = [
                    'title' => $title, 'amount' => $amount, 'currency' => 'IDR',
                    'person_id' => $person->id, 'organization_id' => $org->id, 'user_owner_id' => $ownerId,
                ];

                $track(Lead::create($common + ['pipeline_id' => $leadPipeline?->id, 'pipeline_stage_id' => $leadStages->get($i % max(1, $leadStages->count()))?->id]));

                if ($i < 3) {
                    $track(Deal::create($common + ['pipeline_id' => $dealPipeline?->id, 'pipeline_stage_id' => $dealStages->get($i % max(1, $dealStages->count()))?->id, 'expected_close' => now()->addDays(14 + $i * 7)]));
                }

                $track(Task::create(['name' => 'Follow up '.$first.' ('.$company.')', 'due_at' => now()->addDays($i - 1)->setTime(10, 0), 'user_owner_id' => $ownerId, 'user_assigned_id' => $ownerId]));
            }
        }));
    }

    /** Hapus hanya baris yang dibuat oleh create(). */
    public function delete(int $tenantId): int
    {
        $rows = DB::table('crm_sample_records')->where('tenant_id', $tenantId)->orderByDesc('id')->get();

        DB::transaction(function () use ($rows, $tenantId) {
            foreach ($rows as $row) {
                DB::table($row->table_name)->where('id', $row->row_id)->where('tenant_id', $tenantId)->delete();
            }

            DB::table('crm_sample_records')->where('tenant_id', $tenantId)->delete();
        });

        return $rows->count();
    }
}
