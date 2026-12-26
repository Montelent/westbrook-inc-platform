<?php

use App\Http\Controllers\Management\AuditLogController;
use App\Http\Controllers\Management\StaffInvitationController;
use App\Http\Controllers\Management\UserGovernanceController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');
Route::get('/invitations/{invitation}', [StaffInvitationController::class, 'show'])->middleware('throttle:10,1')->name('invitations.show');
Route::post('/invitations/{invitation}/accept', [StaffInvitationController::class, 'accept'])->middleware('throttle:5,1')->name('invitations.accept');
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
        Route::get('/management/admin/audit', [AuditLogController::class, 'index'])->middleware('can:audit.read')->name('management.admin.audit.index');
        Route::middleware('can:users.manage')->prefix('management/admin')->name('management.admin.')->group(function (): void {
            Route::get('/users', [UserGovernanceController::class, 'index'])->name('users.index');
            Route::post('/users/{user}/requests', [UserGovernanceController::class, 'requestChange'])->name('users.request');
            Route::post('/invitations', [StaffInvitationController::class, 'store'])->name('invitations.store');
            Route::post('/invitations/{invitation}/approve', [StaffInvitationController::class, 'approve'])->middleware('can:roles.manage')->name('invitations.approve');
            Route::post('/invitations/{invitation}/resend', [StaffInvitationController::class, 'resend'])->middleware('can:roles.manage')->name('invitations.resend');
            Route::post('/invitations/{invitation}/cancel', [StaffInvitationController::class, 'cancel'])->middleware('can:roles.manage')->name('invitations.cancel');
            Route::post('/requests/{governanceRequest}/review', [UserGovernanceController::class, 'review'])->middleware('can:roles.manage')->name('requests.review');
        });
    });
});
