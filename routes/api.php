<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\UsePackageSessionController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\ProfessionalController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\CashRegisterController;
use App\Http\Controllers\Api\DailyServiceEntryController;
use App\Http\Controllers\Api\ServicePackagePurchaseController;
use App\Http\Controllers\Api\ServicePackageTemplateController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\CashTransactionController;
use App\Http\Controllers\Api\MonthlyExpenseController;
use App\Http\Controllers\Api\ReportsController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth');

Route::middleware(['auth', \App\Http\Middleware\TenantMiddleware::class, 'throttle:120,1'])->group(function () {
    Route::get('/dashboard', DashboardController::class);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/services/categories', [ServiceController::class, 'categories']);
    Route::get('/cash-registers/open', [CashRegisterController::class, 'open']);
    Route::get('/today-entries', [DailyServiceEntryController::class, 'index'])
        ->defaults('today', true);

    Route::apiResource('customers', CustomerController::class);

    Route::get('/customers/{customer}/packages', [CustomerController::class, 'packages']);
    Route::post('/customers/{customer}/use-package', [UsePackageSessionController::class, 'use']);

    Route::apiResource('services', ServiceController::class);
    Route::apiResource('professionals', ProfessionalController::class);
    Route::apiResource('appointments', AppointmentController::class);
    Route::apiResource('cash-registers', CashRegisterController::class);
    Route::apiResource('daily-service-entries', DailyServiceEntryController::class);

    // Cash Transactions
    Route::apiResource('cash-transactions', CashTransactionController::class);

    // Monthly Expenses
    Route::apiResource('monthly-expenses', MonthlyExpenseController::class);
    Route::get('/monthly-expenses/categories/list', [MonthlyExpenseController::class, 'categories']);
    Route::get('/monthly-expenses/summary/totals', [MonthlyExpenseController::class, 'summary']);

    // Reports
    Route::get('/reports', ReportsController::class);

    // Service Package Templates
    Route::apiResource('service-package-templates', ServicePackageTemplateController::class);

    // Service Package Purchases
    Route::apiResource('service-package-purchases', ServicePackagePurchaseController::class);
});
