<?php

use App\Http\Controllers\Management\AuditLogController;
use App\Http\Controllers\Management\StaffInvitationController;
use App\Http\Controllers\Management\UserGovernanceController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');
Route::get('/staff-invitations/{invitation}/{token}', [StaffInvitationController::class, 'showAcceptance'])->middleware('throttle:10,1')->name('staff-invitations.accept');
Route::post('/staff-invitations/{invitation}/{token}', [StaffInvitationController::class, 'accept'])->middleware('throttle:5,1')->name('staff-invitations.accept.store');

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
        Route::get('/investor', fn () => Inertia::render('Portals/Investor'))->middleware('can:investor.portal.access')->name('investor.home');

        Route::get('/management/admin/audit', [AuditLogController::class, 'index'])->middleware('can:audit.read')->name('management.admin.audit.index');

        Route::prefix('management/admin')->name('management.admin.')->group(function (): void {
            Route::get('/users', [UserGovernanceController::class, 'index'])->middleware('can:users.manage')->name('users.index');
            Route::post('/users/{user}/requests', [UserGovernanceController::class, 'requestChange'])->middleware('can:users.manage')->name('users.request');
            Route::post('/requests/{governanceRequest}/review', [UserGovernanceController::class, 'review'])->middleware(['can:users.manage', 'can:roles.manage'])->name('requests.review');

            Route::get('/invitations', [StaffInvitationController::class, 'index'])->middleware('can:users.invite')->name('invitations.index');
            Route::post('/invitations', [StaffInvitationController::class, 'store'])->middleware('can:users.invite')->name('invitations.store');
            Route::post('/invitations/{invitation}/review', [StaffInvitationController::class, 'review'])->middleware(['can:users.invite', 'can:roles.manage'])->name('invitations.review');
            Route::post('/invitations/{invitation}/resend', [StaffInvitationController::class, 'resend'])->middleware('can:users.invite')->name('invitations.resend');\n            Route::post('/invitations/{invitation}/revoke', [StaffInvitationController::class, 'revoke'])->middleware('can:users.invite')->name('invitations.revoke');
        });
    });
});
