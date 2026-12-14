<?php

namespace VentureDrake\LaravelCrm\Http\Controllers;

/** Halaman Piutang, Otomasi, Audit Log, dan Persetujuan (isinya komponen Livewire). */
class FinanceToolsController extends Controller
{
    public function receivables()
    {
        return view('laravel-crm::finance.receivables');
    }

    public function automation()
    {
        return view('laravel-crm::finance.automation');
    }

    public function auditLog()
    {
        return view('laravel-crm::finance.audit-log');
    }

    public function teamChat()
    {
        return view('laravel-crm::finance.team-chat');
    }

    public function commissions()
    {
        return view('laravel-crm::finance.commissions');
    }

    public function approvals()
    {
        return view('laravel-crm::finance.approvals');
    }
}
