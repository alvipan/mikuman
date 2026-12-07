<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::livewire('/login', 'pages::auth.login')
    ->middleware('guest')
    ->name('login');

Route::middleware('auth')->group(function () {

    // Dashboard utama
    Route::livewire('/dashboard', 'pages::dashboard')
        ->name('dashboard');

    // Manajemen server dan NAS
    Route::livewire('/routers', 'pages::routers.index')
        ->name('routers.index');

    // Operasional server aktif
    Route::middleware('active.server')->group(function () {

        Route::livewire('/routers/dashboard', 'pages::routers.dashboard')
            ->name('router.dashboard');

        Route::livewire('/routers/nas', 'pages::routers.nas.index')
            ->name('router.nas.index');

        Route::livewire('/routers/hotspot', 'pages::routers.hotspot')
            ->name('router.hotspot');

        Route::livewire('/routers/pppoe', 'pages::routers.pppoe')
            ->name('router.pppoe');

        Route::livewire('/routers/resellers', 'pages::routers.resellers.index')
            ->name('router.resellers.index');

        require __DIR__ . '/print.php';

        // Fitur operasional lainnya nantinya di sini.
    });

    // Logout
    Route::post('/logout', function () {
        Auth::logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
