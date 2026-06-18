<?php

use App\Http\Controllers\Admin\Api\DashboardController as ApiDashboardController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Billing\PlanController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/metrics', [ApiDashboardController::class, 'metrics'])->name('admin.metrics');

Route::get('/', function () {
    return response()->json(['message' => 'Admin API']);
})->name('admin.api');

Route::prefix('tenants/{organization}')->group(function () {
    Route::post('/suspend', [TenantController::class, 'suspend'])->name('admin.tenants.suspend');
    Route::post('/reactivate', [TenantController::class, 'reactivate'])->name('admin.tenants.reactivate');
    Route::post('/change-plan', [TenantController::class, 'changePlan'])->name('admin.tenants.change-plan');
    Route::post('/change-status', [TenantController::class, 'changeStatus'])->name('admin.tenants.change-status');
    Route::post('/extend-trial', [TenantController::class, 'extendTrial'])->name('admin.tenants.extend-trial');
});

Route::prefix('users/{user}')->group(function () {
    Route::post('/impersonate', [ImpersonationController::class, 'start'])->name('admin.users.impersonate');
    Route::post('/force-password-reset', [UserController::class, 'forcePasswordReset'])->name('admin.users.force-password-reset');
});

Route::prefix('billing')->name('admin.billing.')->group(function () {
    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::post('/plans/{plan}/archive', [PlanController::class, 'archive'])->name('plans.archive');
});

Route::get('/audit-log/export.csv', [AuditLogController::class, 'exportCsv'])->name('admin.audit-log.export');
