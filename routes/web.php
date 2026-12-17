<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseKeyController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? to_route('dashboard') : to_route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/print-preview', [ExpenseController::class, 'printPreview'])->name('expenses.print-preview');
    Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
    Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/annual', [ReportController::class, 'annual'])->name('reports.annual');
    Route::get('/reports/expenses.pdf', [ReportController::class, 'expensesPdf'])->name('reports.expenses-pdf');
    Route::prefix('settings')->group(function () {
        Route::get('/', fn () => to_route('settings.index'));
        Route::get('/database-backup', [SettingController::class, 'index'])->name('settings.index');
        Route::get('/database-restore', [SettingController::class, 'restorePage'])->name('database-restore.index');
        Route::post('/database-restore', [SettingController::class, 'restore'])->name('database-restore.store');
        Route::get('/dashboard', [SettingController::class, 'dashboard'])->name('settings.dashboard');
        Route::post('/dashboard', [SettingController::class, 'updateDashboardFeature'])->name('settings.dashboard.update');
        Route::put('/database-backup', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/database-backup/open-folder', [SettingController::class, 'openBackupFolder'])->name('settings.open-backup-folder');
        Route::post('/database-backup/create', [SettingController::class, 'backup'])->name('settings.backup');
        Route::get('/categories', [ExpenseCategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [ExpenseCategoryController::class, 'create'])->name('categories.create');
        Route::post('/categories', [ExpenseCategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}/edit', [ExpenseCategoryController::class, 'edit'])->name('categories.edit');
        Route::put('/categories/{category}', [ExpenseCategoryController::class, 'update'])->name('categories.update');
        Route::get('/expense-keys', [ExpenseKeyController::class, 'index'])->name('expense-keys.index');
        Route::get('/expense-keys/create', [ExpenseKeyController::class, 'create'])->name('expense-keys.create');
        Route::post('/expense-keys', [ExpenseKeyController::class, 'store'])->name('expense-keys.store');
        Route::post('/expense-keys/{expenseKey}/status', [ExpenseKeyController::class, 'updateStatus'])->name('expense-keys.status');
        Route::get('/expense-keys/{expenseKey}/available-expenses', [ExpenseKeyController::class, 'availableExpenses'])->name('expense-keys.available-expenses');
        Route::post('/expense-keys/{expenseKey}/expenses', [ExpenseKeyController::class, 'assignExpenses'])->name('expense-keys.expenses.assign');
        Route::post('/expense-keys/{expenseKey}/expenses/{expense}/remove', [ExpenseKeyController::class, 'removeExpense'])->name('expense-keys.expenses.remove');
        Route::get('/expense-keys/{expenseKey}', [ExpenseKeyController::class, 'show'])->name('expense-keys.show');
        Route::get('/expense-keys/{expenseKey}/edit', [ExpenseKeyController::class, 'edit'])->name('expense-keys.edit');
        Route::put('/expense-keys/{expenseKey}', [ExpenseKeyController::class, 'update'])->name('expense-keys.update');
        Route::delete('/expense-keys/{expenseKey}', [ExpenseKeyController::class, 'destroy'])->name('expense-keys.destroy');
    });
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
