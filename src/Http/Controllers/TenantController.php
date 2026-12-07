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
