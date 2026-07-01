<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Billing\BillingSettingsController;
use App\Http\Controllers\Admin\Billing\CollectionsController;
use App\Http\Controllers\Admin\Billing\InvoiceController;
use App\Http\Controllers\Admin\Billing\PlanController;
use App\Http\Controllers\Admin\Billing\SubscriptionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');

Route::get('/help', [HelpController::class, 'index'])->name('admin.help');

Route::get('/tenants', [TenantController::class, 'index'])->name('admin.tenants.index');
Route::get('/tenants/{organization}', [TenantController::class, 'show'])->name('admin.tenants.show');

Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
Route::get('/users/{user}', [UserController::class, 'show'])->name('admin.users.show');

Route::get('/audit-log', [AuditLogController::class, 'index'])->name('admin.audit-log.index');

Route::prefix('billing')->name('admin.billing.')->group(function () {
    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/collections', [CollectionsController::class, 'index'])->name('collections.index');

    Route::get('/settings', [BillingSettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [BillingSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/test-connection', [BillingSettingsController::class, 'testConnection'])->name('settings.test-connection');
});

Route::get('/impersonation/{token}/consume', [ImpersonationController::class, 'consume'])
    ->middleware('signed')
    ->name('impersonation.consume');
