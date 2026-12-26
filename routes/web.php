<?php

use App\Http\Controllers\Management\AuditLogController;\nuse App\Http\Controllers\Management\UserGovernanceController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');
Route::middleware(['auth', 'verified', 'account.active'])->group(function (): void {
    Route::get('/dashboard', fn () => Inertia::render('Dashboard'))->name('dashboard');
    Route::get('/settings/security', fn () => Inertia::render('Security/TwoFactor'))->name('security.settings');
    Route::middleware('privileged.mfa')->group(function (): void {
        Route::get('/management', fn () => Inertia::render('Portals/Management'))->middleware('can:management.access')->name('management.home');
        Route::get('/trading', fn () => Inertia::render('Portals/Trading'))->middleware('can:trading.access')->name('trading.home');
        Route::get('/compliance', fn () => Inertia::render('Portals/Compliance'))->middleware('can:compliance.access')->name('compliance.home');
        Route::get('/finance', fn () => Inertia::render('Portals/Finance'))->middleware('can:finance.access')->name('finance.home');
        Route::get('/risk', fn () => Inertia::render('Portals/Risk'))->middleware('can:risk.access')->name('risk.home');
        Route::get('/operations', fn () => Inertia::render('Portals/Operations'))->middleware('can:operations.access')->name('operations.home');
        Route::get('/investor', fn () => Inertia::render('Portals/Investor'))->middleware(['privileged.mfa', 'can:investor.portal.access'])->name('investor.home');
        Route::get('/management/admin/audit', [AuditLogController::class, 'index'])->middleware('can:audit.read')->name('management.admin.audit.index');\n        Route::middleware('can:users.manage')->prefix('management/admin')->name('management.admin.')->group(function (): void {
            Route::get('/users', [UserGovernanceController::class, 'index'])->name('users.index');
            Route::post('/users/{user}/requests', [UserGovernanceController::class, 'requestChange'])->name('users.request');
            Route::post('/requests/{governanceRequest}/review', [UserGovernanceController::class, 'review'])->middleware('can:roles.manage')->name('requests.review');
        });
    });
});
