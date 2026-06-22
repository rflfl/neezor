<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\CashRegisterController;
use App\Http\Controllers\Api\CashTransactionController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DailyServiceEntryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseCategoryController;
use App\Http\Controllers\Api\MonthlyExpenseController;
use App\Http\Controllers\Api\MyDataController;
use App\Http\Controllers\Api\ProfessionalController;
use App\Http\Controllers\Api\ReconsentController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\ServiceCategoryController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\ServicePackagePurchaseController;
use App\Http\Controllers\Api\ServicePackageTemplateController;
use App\Http\Controllers\Api\UsePackageSessionController;
use App\Http\Middleware\TenantMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth');

Route::middleware(['auth', TenantMiddleware::class, 'throttle:120,1'])->group(function () {
    Route::get('/dashboard', DashboardController::class);

    // Billing portal
    Route::get('/billing/snapshot', [BillingController::class, 'snapshot']);
    Route::post('/billing/change-plan', [BillingController::class, 'changePlan']);
    Route::post('/billing/schedule-cancel', [BillingController::class, 'scheduleCancel']);
    Route::post('/billing/cancel-scheduled-cancel', [BillingController::class, 'cancelScheduledCancel']);
    Route::post('/billing/subscribe', [BillingController::class, 'subscribe']);
    Route::get('/billing/subscribe/status', [BillingController::class, 'subscribeStatus']);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/services/categories', [ServiceController::class, 'categories']);
    Route::get('/cash-registers/open', [CashRegisterController::class, 'open']);
    Route::get('/cash-registers/stale', [CashRegisterController::class, 'stale'])->name('cash-registers.stale');
    Route::get('/today-entries', [DailyServiceEntryController::class, 'index'])
        ->defaults('today', true);

    Route::apiResource('customers', CustomerController::class);

    Route::get('/customers/{customer}/packages', [CustomerController::class, 'packages']);
    Route::post('/customers/{customer}/use-package', [UsePackageSessionController::class, 'use']);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/service-categories/list/all', [ServiceCategoryController::class, 'listAll']);
    Route::apiResource('service-categories', ServiceCategoryController::class);

    Route::apiResource('services', ServiceController::class);
    Route::apiResource('professionals', ProfessionalController::class);
    Route::apiResource('appointments', AppointmentController::class);
    Route::apiResource('cash-registers', CashRegisterController::class);
    Route::apiResource('daily-service-entries', DailyServiceEntryController::class);

    // Cash Transactions
    Route::apiResource('cash-transactions', CashTransactionController::class);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/expense-categories/list/all', [ExpenseCategoryController::class, 'listAll']);
    Route::apiResource('expense-categories', ExpenseCategoryController::class);

    // Monthly Expenses
    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/monthly-expenses/categories/list', [MonthlyExpenseController::class, 'categories']);
    Route::get('/monthly-expenses/summary/totals', [MonthlyExpenseController::class, 'summary']);
    Route::apiResource('monthly-expenses', MonthlyExpenseController::class);

    // Reports
    Route::get('/reports', ReportsController::class);

    // Service Package Templates
    Route::apiResource('service-package-templates', ServicePackageTemplateController::class);

    // Service Package Purchases
    Route::apiResource('service-package-purchases', ServicePackagePurchaseController::class);

    // Consent
    Route::post('/consent/reconsent', [ReconsentController::class, 'store'])->name('consent.reconsent');

    // My Data (LGPD)
    Route::get('/my-data', [MyDataController::class, 'show'])->name('my-data.show');
    Route::put('/my-data', [MyDataController::class, 'update'])->name('my-data.update');
    Route::post('/my-data/export', [MyDataController::class, 'export'])->name('my-data.export');
});
