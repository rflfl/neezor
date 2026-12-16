<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\BusinessHourController;
use App\Http\Controllers\Api\CashReconciliationController;
use App\Http\Controllers\Api\CashTransactionController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DailyServiceEntryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseCategoryController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\LoyaltyAdjustmentController;
use App\Http\Controllers\Api\MonthlyExpenseController;
use App\Http\Controllers\Api\MyDataController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\OrganizationInvitationController;
use App\Http\Controllers\Api\OrganizationLoyaltySettingsController;
use App\Http\Controllers\Api\OrganizationSwitchController;
use App\Http\Controllers\Api\OrganizationUserController;
use App\Http\Controllers\Api\ProfessionalController;
use App\Http\Controllers\Api\ProfessionalTimeBlockController;
use App\Http\Controllers\Api\ReconsentController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\ServiceCategoryController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\OrganizationInvitationAcceptController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Middleware\TenantMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth');

Route::post('/invitations/{token}/accept', [OrganizationInvitationAcceptController::class, 'accept'])
    ->middleware('throttle:20,1')
    ->name('invitations.accept');

Route::get('/public/{slug}/availability', [PublicBookingController::class, 'availability'])
    ->middleware('throttle:30,1')
    ->name('public-booking.availability');

Route::post('/public/{slug}/appointments', [PublicBookingController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('public-booking.store');

Route::middleware(['auth', TenantMiddleware::class, 'throttle:120,1'])->group(function () {
    Route::get('/dashboard', DashboardController::class);
    Route::post('/imports/{id}/refresh', [ImportController::class, 'refresh']);
    Route::post('/imports/{id}/confirm', [ImportController::class, 'confirm']);
    Route::post('/imports', [ImportController::class, 'store']);
    Route::get('/imports/templates/{entity}/{format}', [ImportController::class, 'template'])
        ->whereIn('entity', ['customers', 'services'])->whereIn('format', ['csv', 'xlsx']);
    Route::get('/imports/{id}/rows', [ImportController::class, 'rows']);
    Route::get('/imports/{id}', [ImportController::class, 'show']);

    // Billing portal
    Route::get('/billing/snapshot', [BillingController::class, 'snapshot']);
    Route::post('/billing/change-plan', [BillingController::class, 'changePlan']);
    Route::post('/billing/schedule-cancel', [BillingController::class, 'scheduleCancel']);
    Route::post('/billing/cancel-scheduled-cancel', [BillingController::class, 'cancelScheduledCancel']);
    Route::post('/billing/subscribe', [BillingController::class, 'subscribe']);
    Route::get('/billing/subscribe/status', [BillingController::class, 'subscribeStatus']);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/services/categories', [ServiceController::class, 'categories']);
    Route::get('/today-entries', [DailyServiceEntryController::class, 'index'])
        ->defaults('today', true);
    Route::get('/customers/{customer}/loyalty-history', [CustomerController::class, 'loyaltyHistory']);
    Route::post('/customers/{customer}/loyalty-adjustments', [LoyaltyAdjustmentController::class, 'store']);

    Route::apiResource('customers', CustomerController::class);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/service-categories/list/all', [ServiceCategoryController::class, 'listAll']);
    Route::apiResource('service-categories', ServiceCategoryController::class);

    Route::apiResource('services', ServiceController::class);
    Route::apiResource('professionals', ProfessionalController::class);
    Route::get('/professionals/{professional}/time-blocks', [ProfessionalTimeBlockController::class, 'index']);
    Route::post('/professionals/{professional}/time-blocks', [ProfessionalTimeBlockController::class, 'store']);
    Route::delete('/professionals/{professional}/time-blocks/{timeBlock}', [ProfessionalTimeBlockController::class, 'destroy']);
    Route::apiResource('appointments', AppointmentController::class);
    Route::apiResource('daily-service-entries', DailyServiceEntryController::class);

    // Cash Transactions
    Route::apiResource('cash-transactions', CashTransactionController::class);

    // Cash Reconciliations (imutável — só criação e listagem, sem update/delete)
    Route::apiResource('cash-reconciliations', CashReconciliationController::class)->only(['index', 'store']);

    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/expense-categories/list/all', [ExpenseCategoryController::class, 'listAll']);
    Route::apiResource('expense-categories', ExpenseCategoryController::class);

    // Monthly Expenses
    // Rotas específicas DEVEM vir antes dos apiResource para evitar conflito
    Route::get('/monthly-expenses/categories/list', [MonthlyExpenseController::class, 'categories']);
    Route::get('/monthly-expenses/summary/totals', [MonthlyExpenseController::class, 'summary']);
    Route::apiResource('monthly-expenses', MonthlyExpenseController::class);

    // Organization
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

    Route::get('/organization/users', [OrganizationUserController::class, 'index']);
    Route::put('/organization/users/{user}', [OrganizationUserController::class, 'update']);
    Route::delete('/organization/users/{user}', [OrganizationUserController::class, 'destroy']);
    Route::get('/organization/loyalty-settings', [OrganizationLoyaltySettingsController::class, 'show']);
    Route::put('/organization/loyalty-settings', [OrganizationLoyaltySettingsController::class, 'update']);
    Route::get('/organization', [OrganizationController::class, 'show']);
    Route::post('/organization', [OrganizationController::class, 'update']);
    Route::post('/organization/switch', OrganizationSwitchController::class);
    Route::get('/organization/business-hours', [BusinessHourController::class, 'index']);
    Route::put('/organization/business-hours', [BusinessHourController::class, 'update']);
    Route::get('/organization/invitations', [OrganizationInvitationController::class, 'index']);
    Route::post('/organization/invitations', [OrganizationInvitationController::class, 'store']);
    Route::delete('/organization/invitations/{invitation}', [OrganizationInvitationController::class, 'destroy']);

    // Reports
    Route::get('/reports', ReportsController::class);
    Route::get('/reports/pdf', [ReportsController::class, 'pdf']);
    Route::get('/reports/professionals-performance', [ReportsController::class, 'professionalsPerformance']);

    // Consent
    Route::post('/consent/reconsent', [ReconsentController::class, 'store'])->name('consent.reconsent');

    // My Data (LGPD)
    Route::get('/my-data', [MyDataController::class, 'show'])->name('my-data.show');
    Route::put('/my-data', [MyDataController::class, 'update'])->name('my-data.update');
    Route::post('/my-data/export', [MyDataController::class, 'export'])->name('my-data.export');
});
