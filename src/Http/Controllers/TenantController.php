<?php

namespace VentureDrake\LaravelCrm\Http\Controllers;

class TenantController extends Controller
{
    public function index()
    {
        return view('laravel-crm::tenants.index');
    }

    public function dashboard()
    {
        return view('laravel-crm::tenants.dashboard');
    }

    /** Login sebagai user tenant (impersonate). Form POST biasa: aman dari polling Livewire yang masih terbuka di halaman lama. */
    public function impersonate(int $userId)
    {
        abort_unless(\VentureDrake\LaravelCrm\Support\CurrentTenant::isSuperAdmin(), 403);

        $userModel = config('auth.providers.users.model');
        $target = \VentureDrake\LaravelCrm\Support\CurrentTenant::withoutTenancy(
            fn () => $userModel::withoutGlobalScopes()->find($userId)
        );

        if (! $target || ! empty($target->is_super_admin) || ! $target->tenant_id) {
            return back()->with('error', 'User tidak bisa dipakai login.');
        }

        if ((int) $target->crm_access !== 1) {
            return back()->with('error', 'User ini tidak punya akses CRM.');
        }

        if (! \VentureDrake\LaravelCrm\Models\Tenant::find($target->tenant_id)?->isUsable()) {
            return back()->with('error', 'Tenant sedang nonaktif atau sudah kedaluwarsa.');
        }

        \VentureDrake\LaravelCrm\Support\TenantAuditLog::record('tenant.impersonate.start', $target->tenant_id, ['user_id' => $target->id, 'email' => $target->email]);

        $adminId = auth()->id();
        session()->forget('acting_tenant_id');
        auth()->login($target);
        session()->regenerate();
        session(['impersonator_id' => $adminId]);

        return redirect()->route('laravel-crm.dashboard');
    }

    /** Kembali ke akun super admin setelah "login sebagai" user tenant. */
    public function stopImpersonating()
    {
        $adminId = session('impersonator_id');
        abort_unless($adminId, 403);

        $userModel = config('auth.providers.users.model');
        $admin = \VentureDrake\LaravelCrm\Support\CurrentTenant::withoutTenancy(
            fn () => $userModel::withoutGlobalScopes()->find($adminId)
        );
        abort_unless($admin && ! empty($admin->is_super_admin), 403);

        $tenantId = auth()->user()?->tenant_id;
        $as = auth()->user()?->email;

        auth()->login($admin);
        session()->forget('impersonator_id');
        session()->regenerate();

        \VentureDrake\LaravelCrm\Support\TenantAuditLog::record('tenant.impersonate.stop', $tenantId, ['as' => $as]);

        return redirect()->route('laravel-crm.tenants.index');
    }

    public function leave()
    {
        session()->forget('acting_tenant_id');
        \VentureDrake\LaravelCrm\Support\TenantAuditLog::record('tenant.leave');

        return redirect()->route('laravel-crm.tenants.index');
    }
}
