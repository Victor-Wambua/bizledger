<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CategoriseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ApprovalsController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\ReconcileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);
Route::get('/', fn () => auth()->check() ? redirect()->route('businesses.index') : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/security/mfa', [MfaController::class, 'status'])->name('mfa.status');
    Route::get('/security/mfa/challenge', [MfaController::class, 'challenge'])->name('mfa.challenge');
    Route::post('/security/mfa/challenge', [MfaController::class, 'verify'])->middleware('throttle:10,1')->name('mfa.verify');
    Route::get('/security/mfa/setup', [MfaController::class, 'setup'])->name('mfa.setup');
    Route::post('/security/mfa/setup', [MfaController::class, 'confirm'])->middleware('throttle:10,1')->name('mfa.confirm');
    Route::post('/security/mfa/recovery', [MfaController::class, 'regenerate'])->middleware('throttle:10,1')->name('mfa.recovery');
    Route::post('/security/mfa/disable', [MfaController::class, 'disable'])->middleware('throttle:10,1')->name('mfa.disable');
});

Route::middleware(['auth', 'mfa'])->group(function () {
    Route::get('/invitations/{token}', [BusinessController::class, 'acceptInvitation'])->name('invitations.accept');
    Route::get('/businesses', [BusinessController::class, 'index'])->name('businesses.index');
    Route::get('/businesses/new', [BusinessController::class, 'create'])->name('businesses.create');
    Route::post('/businesses', [BusinessController::class, 'store'])->name('businesses.store');

    Route::prefix('b/{business}')->middleware('business')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::post('/transactions/cash', [TransactionController::class, 'storeCash'])->name('transactions.cash');
        Route::post('/transactions/{transaction}/categorise', [TransactionController::class, 'categorise'])->name('transactions.categorise');
        Route::post('/transactions/{transaction}/reverse', [TransactionController::class, 'reverse'])->name('transactions.reverse');
        Route::post('/transactions/{transaction}/correct', [TransactionController::class, 'correct'])->name('transactions.correct');
        Route::get('/recurring', [TransactionController::class, 'recurring'])->name('recurring');

        Route::get('/categorise', [CategoriseController::class, 'index'])->name('categorise');
        Route::post('/categorise/apply-rules', [CategoriseController::class, 'applyRules'])->name('categorise.rules');

        Route::get('/import', [ImportController::class, 'index'])->name('import');
        Route::post('/import/preview', [ImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/run', [ImportController::class, 'run'])->name('import.run');
        Route::get('/import/batches/{batch}', [ImportController::class, 'batch'])->name('import.batch');
        Route::post('/import/profiles', [ImportController::class, 'saveProfile'])->name('import.profiles');
        Route::get('/import/sample/{key}', [ImportController::class, 'sample'])->name('import.sample');

        Route::get('/reconcile', [ReconcileController::class, 'index'])->name('reconcile');
        Route::post('/reconcile/scan', [ReconcileController::class, 'scan'])->name('reconcile.scan');
        Route::post('/reconcile/matches/{match}/confirm', [ReconcileController::class, 'confirm'])->name('reconcile.confirm');
        Route::post('/reconcile/matches/{match}/reject', [ReconcileController::class, 'reject'])->name('reconcile.reject');
        Route::post('/reconcile/matches/{match}/undo', [ReconcileController::class, 'undo'])->name('reconcile.undo');
        Route::post('/reconcile/matches/{match}/duplicate', [ReconcileController::class, 'duplicate'])->name('reconcile.duplicate');
        Route::post('/reconcile/transactions/{transaction}/classify', [ReconcileController::class, 'classify'])->name('reconcile.classify');
        Route::post('/reconcile/transactions/{transaction}/link', [ReconcileController::class, 'link'])->name('reconcile.link');
        Route::post('/reconcile/transactions/{transaction}/transfer', [ReconcileController::class, 'transfer'])->name('reconcile.transfer');
        Route::get('/approvals', [ApprovalsController::class, 'index'])->name('approvals');
        Route::post('/approvals/{approval}', [ReconcileController::class, 'decide'])->name('approvals.decide');

        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('/invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
        Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
        Route::get('/customers/{customer}/statement', [InvoiceController::class, 'statement'])->name('customers.statement');

        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::post('/expenses/{expense}/void', [ExpenseController::class, 'void'])->name('expenses.void');
        Route::get('/receipts/{receipt}', [ExpenseController::class, 'receipt'])->name('receipts.show');

        Route::get('/reports/{tab?}', [ReportController::class, 'index'])->name('reports');
        Route::get('/assistant', [AssistantController::class, 'index'])->name('assistant');
        Route::post('/assistant', [AssistantController::class, 'ask'])->name('assistant.ask');

        Route::get('/export/{what}.{fmt}', [ExportController::class, 'download'])->name('export')->whereIn('fmt', ['csv', 'xlsx', 'pdf']);

        Route::get('/settings/{tab?}', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/team/invite', [SettingsController::class, 'invite'])->name('settings.invite');
        Route::post('/settings/team/{member}/role', [SettingsController::class, 'role'])->name('settings.role');
        Route::post('/settings/periods/lock', [SettingsController::class, 'lock'])->name('settings.lock');
        Route::post('/settings/periods/reopen', [SettingsController::class, 'reopenRequest'])->name('settings.reopen');
        Route::post('/settings/categories', [SettingsController::class, 'category'])->name('settings.category');
        Route::post('/settings/rules', [SettingsController::class, 'rule'])->name('settings.rule');
        Route::post('/settings/tokens', [SettingsController::class, 'token'])->name('settings.token');
        Route::post('/settings/tokens/{token}/revoke', [SettingsController::class, 'revokeToken'])->name('settings.token.revoke');
        Route::post('/settings/business', [SettingsController::class, 'updateBusiness'])->name('settings.business');
    });
});
