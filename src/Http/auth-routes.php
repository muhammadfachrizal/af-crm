<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use VentureDrake\LaravelCrm\Livewire\Auth\ForgotPassword;
use VentureDrake\LaravelCrm\Livewire\Auth\Login;
use VentureDrake\LaravelCrm\Livewire\Auth\ResetPassword;

/*
|--------------------------------------------------------------------------
| CRM Authentication Routes
|--------------------------------------------------------------------------
|
| Self-contained auth routes for the CRM package. These do NOT require
| the host Laravel app to have its own auth scaffolding (Fortify, Breeze, etc).
|
*/

Route::middleware('guest')->group(function () {
    Route::get('login', Login::class)
        ->name('laravel-crm.login');

    Route::get('password/reset', ForgotPassword::class)
        ->name('laravel-crm.password.request');

    Route::get('password/reset/{token}', ResetPassword::class)
        ->name('password.reset');
});

Route::get('demo', 'VentureDrake\\LaravelCrm\\Http\\Controllers\\DemoController@form')
    ->middleware('guest')->name('laravel-crm.demo.register');
Route::post('demo', 'VentureDrake\\LaravelCrm\\Http\\Controllers\\DemoController@register')
    ->middleware(['guest', 'throttle:15,60'])->name('laravel-crm.demo.store');

Route::get('demo/verify/{token}', 'VentureDrake\\LaravelCrm\\Http\\Controllers\\DemoController@verify')
    ->middleware(['guest', 'throttle:30,10'])->name('laravel-crm.demo.verify');
Route::post('demo/verify/{token}', 'VentureDrake\\LaravelCrm\\Http\\Controllers\\DemoController@activate')
    ->middleware(['guest', 'throttle:10,10'])->name('laravel-crm.demo.activate');
Route::get('ajukan-demo', 'VentureDrake\\LaravelCrm\\Http\\Controllers\\DemoController@requestForm')
    ->name('laravel-crm.demo.request');
Route::post('ajukan-demo', 'VentureDrake\\LaravelCrm\\Http\\Controllers\\DemoController@requestStore')
    ->middleware('throttle:5,10')->name('laravel-crm.demo.request.store');

Route::post('logout', function () {
    Auth::logout();

    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('laravel-crm.login');
})->name('laravel-crm.logout');
