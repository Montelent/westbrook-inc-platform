<?php

use App\Http\Controllers\Management\AuditLogController;
use App\Http\Controllers\Management\FinanceControlController;
use App\Http\Controllers\Management\FinanceReportController;
use App\Http\Controllers\Management\StaffInvitationController;
use App\Http\Controllers\Management\TreasuryController;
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
        Route::get('/finance', [FinanceControlController::class, 'index'])->middleware('can:finance.access')->name('finance.home');
        Route::get('/finance/reports', [FinanceReportController::class, 'index'])->middleware('can:finance.reports.read')->name('finance.reports');
        Route::get('/finance/reports/trial-balance.csv', [FinanceReportController::class, 'export'])->middleware(['can:finance.reports.read', 'throttle:10,1'])->name('finance.reports.trial-balance.export');
        Route::get('/finance/treasury', [TreasuryController::class, 'index'])->middleware('can:treasury.access')->name('finance.treasury.index');
        Route::post('/finance/treasury/accounts', [TreasuryController::class, 'createBankAccount'])->middleware('can:treasury.accounts.manage')->name('finance.treasury.accounts.create');
        Route::post('/finance/treasury/accounts/{bankAccount}/statements', [TreasuryController::class, 'importStatement'])->middleware(['can:treasury.statements.import', 'throttle:10,1'])->name('finance.treasury.statements.import');
        Route::post('/finance/treasury/reconciliations', [TreasuryController::class, 'createReconciliation'])->middleware('can:treasury.reconciliation.manage')->name('finance.treasury.reconciliations.create');
        Route::post('/finance/treasury/reconciliations/{reconciliation}/lines/{line}/match', [TreasuryController::class, 'matchLine'])->middleware('can:treasury.reconciliation.manage')->name('finance.treasury.reconciliations.match');
        Route::post('/finance/treasury/reconciliations/{reconciliation}/lines/{line}/exclude', [TreasuryController::class, 'excludeLine'])->middleware('can:treasury.reconciliation.manage')->name('finance.treasury.reconciliations.exclude');
        Route::post('/finance/treasury/reconciliations/{reconciliation}/lines/{line}/unmatch', [TreasuryController::class, 'unmatchLine'])->middleware('can:treasury.reconciliation.manage')->name('finance.treasury.reconciliations.unmatch');
        Route::post('/finance/treasury/reconciliations/{reconciliation}/lines/{line}/reinclude', [TreasuryController::class, 'reincludeLine'])->middleware('can:treasury.reconciliation.manage')->name('finance.treasury.reconciliations.reinclude');
        Route::post('/finance/treasury/reconciliations/{reconciliation}/submit', [TreasuryController::class, 'submitReconciliation'])->middleware('can:treasury.reconciliation.manage')->name('finance.treasury.reconciliations.submit');
        Route::post('/finance/treasury/reconciliations/{reconciliation}/review', [TreasuryController::class, 'reviewReconciliation'])->middleware('can:treasury.reconciliation.review')->name('finance.treasury.reconciliations.review');
        Route::get('/risk', fn () => Inertia::render('Portals/Risk'))->middleware('can:risk.access')->name('risk.home');
        Route::get('/operations', fn () => Inertia::render('Portals/Operations'))->middleware('can:operations.access')->name('operations.home');
        Route::get('/investor', fn () => Inertia::render('Portals/Investor'))->middleware(['privileged.mfa', 'can:investor.portal.access'])->name('investor.home');
        Route::post('/finance/accounts', [FinanceControlController::class, 'createAccount'])->middleware('can:finance.accounts.manage')->name('finance.accounts.create');
        Route::patch('/finance/accounts/{account}/status', [FinanceControlController::class, 'accountStatus'])->middleware('can:finance.accounts.manage')->name('finance.accounts.status');
        Route::post('/finance/periods', [FinanceControlController::class, 'createPeriod'])->middleware('can:finance.periods.manage')->name('finance.periods.create');
        Route::post('/finance/periods/{period}/close', [FinanceControlController::class, 'closePeriod'])->middleware('can:finance.periods.manage')->name('finance.periods.close');
        Route::post('/finance/journals/{journal}/submit', [FinanceControlController::class, 'submitJournal'])->middleware('can:finance.ledger.draft')->name('finance.journals.submit');
        Route::post('/finance/journals/{journal}/review', [FinanceControlController::class, 'reviewJournal'])->middleware('can:finance.ledger.review')->name('finance.journals.review');
        Route::post('/finance/journals/{journal}/post', [FinanceControlController::class, 'postJournal'])->middleware('can:finance.ledger.post')->name('finance.journals.post');
        Route::post('/finance/company-items/{item}/evidence', [FinanceControlController::class, 'uploadCompanyItemEvidence'])->middleware(['can:finance.company_items.evidence.upload', 'throttle:10,1'])->name('finance.company-items.evidence.upload');
        Route::get('/finance/company-items/{item}/evidence/{evidence}', [FinanceControlController::class, 'downloadCompanyItemEvidence'])->middleware(['can:finance.company_items.evidence.read', 'throttle:30,1'])->name('finance.company-items.evidence.download');
        Route::post('/finance/company-items', [FinanceControlController::class, 'createCompanyItem'])->middleware('can:finance.company_items.create')->name('finance.company-items.create');
        Route::post('/finance/company-items/{item}/cancel', [FinanceControlController::class, 'cancelCompanyItem'])->middleware('can:finance.company_items.cancel')->name('finance.company-items.cancel');
        Route::post('/finance/company-items/{item}/submit', [FinanceControlController::class, 'submitCompanyItem'])->middleware('can:finance.company_items.submit')->name('finance.company-items.submit');
        Route::post('/finance/company-items/{item}/review', [FinanceControlController::class, 'reviewCompanyItem'])->middleware('can:finance.company_items.approve')->name('finance.company-items.review');
        Route::post('/finance/company-items/{item}/journal', [FinanceControlController::class, 'createCompanyJournal'])->middleware('can:finance.company_items.post')->name('finance.company-items.journal');
        Route::post('/finance/company-items/{item}/posted', [FinanceControlController::class, 'markCompanyItemPosted'])->middleware('can:finance.company_items.post')->name('finance.company-items.posted');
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
