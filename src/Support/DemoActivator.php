<?php

namespace VentureDrake\LaravelCrm\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use VentureDrake\LaravelCrm\Models\Tenant;

/** Membuat tenant demo dari pendaftaran yang menunggu. */
class DemoActivator
{
    public function __construct(protected TenantProvisioner $provisioner, protected SampleData $sample) {}

    /** @return \Illuminate\Contracts\Auth\Authenticatable user admin tenant baru */
    public function activate(object $pending, string $via)
    {
        $data = json_decode($pending->payload, true);
        $days = max(1, (int) config('laravel-crm.demo.days'));
        $template = (int) (config('laravel-crm.demo.template_tenant_id') ?: Tenant::orderBy('id')->value('id') ?: 1);

        [$tenant, $user] = DB::transaction(function () use ($data, $days, $template, $pending) {
            [$tenant, $user] = $this->provisioner->createTenant([
                'name' => $data['company'],
                'code' => 'DEMO'.strtoupper(Str::random(8)),
                'email' => $data['email'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'starts_at' => today(),
                'expires_at' => today()->addDays($days),
                'max_users' => (int) config('laravel-crm.demo.max_users'),
            ], ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']], $template,
                // tanpa 'roles' (role Admin dibuat sendiri)
                array_values(array_diff(array_keys(TenantProvisioner::GROUPS), ['roles'])));

            $disabled = (array) config('laravel-crm.demo.disabled_modules');
            $tenant->forceFill(['is_demo' => true, 'modules' => array_values(array_diff(array_keys(TenantModules::ALL), $disabled))])->save();

            DB::table('crm_demo_registrations')->insert([
                'tenant_id' => $tenant->id, 'name' => $data['name'], 'email' => $data['email'], 'company' => $data['company'],
                'phone' => $data['phone'], 'industry' => $data['industry'], 'company_size' => $data['company_size'],
                'address' => $data['address'], 'ip' => $pending->ip, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('crm_demo_pending')->where('id', $pending->id)->delete();

            return [$tenant, $user];
        });

        // nama perusahaan pendaftar, bukan milik tenant template
        DB::table(config('laravel-crm.db_table_prefix').'settings')->where('tenant_id', $tenant->id)->where('name', 'organization_name')->update(['value' => $data['company']]);

        try {
            $this->sample->create($tenant->id, $user->getKey());
        } catch (\Throwable $e) {
            report($e); // akun tetap bisa dipakai walau data contoh gagal
        }

        DemoNotifier::send('Akun demo aktif', ['Perusahaan' => $data['company'], 'Email' => $data['email'], 'Lewat' => $via]);

        return $user;
    }
}
