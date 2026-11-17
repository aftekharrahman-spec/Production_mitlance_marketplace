<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Marketplace\AccountModeController;
use App\Http\Controllers\Marketplace\DashboardController;
use App\Http\Controllers\Support\DashboardController as SupportDashboardController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public marketplace
|--------------------------------------------------------------------------
*/
Route::get('/', fn () => Inertia::render('welcome'))->name('home');

/*
|--------------------------------------------------------------------------
| Marketplace members (buyer / seller dashboards)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'member'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::put('account/mode', [AccountModeController::class, 'update'])->name('account.mode.update');

    Route::get('become-a-seller', fn () => Inertia::render('seller/activate'))->name('seller.activate.show');
    Route::post('become-a-seller', [AccountModeController::class, 'activateSeller'])->name('seller.activate');
});

/*
|--------------------------------------------------------------------------
| Support panel
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'permission:'.Permission::AccessSupport->value])
    ->prefix('support')
    ->name('support.')
    ->group(function () {
        Route::get('/', SupportDashboardController::class)->name('dashboard');
    });

/*
|--------------------------------------------------------------------------
| Admin panel
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'permission:'.Permission::AccessAdmin->value])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
    });

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
