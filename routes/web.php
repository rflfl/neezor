<?php

use App\Http\Controllers\Admin\ImpersonationExitController;
use App\Http\Controllers\OrganizationInvitationAcceptController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\SupportController;
use App\Http\Middleware\TenantMiddleware;
use App\Models\Customer;
use App\Models\Plan;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'plans' => Plan::active()->orderBy('price_cents')->get()->map(fn (Plan $plan) => [
            'slug' => $plan->slug,
            'name' => $plan->name,
            'description' => $plan->description,
            'price_cents' => $plan->price_cents,
            'trial_days' => $plan->trial_days,
            'max_professionals' => $plan->features['max_professionals'] ?? null,
        ]),
    ]);
})->name('welcome');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    TenantMiddleware::class,
    ...(config('app.env') === 'local' ? [] : ['verified']),
])->group(function () {
    Route::get('/dashboard', function () {
        return Inertia::render('Dashboard');
    })->name('dashboard');

    Route::get('/agenda', function () {
        return Inertia::render('Appointments');
    })->name('appointments');

    Route::get('/clientes', function () {
        return Inertia::render('Customers');
    })->name('customers');

    Route::get('/clientes/{customer}', function (Customer $customer) {
        return Inertia::render('Customer', ['customer' => $customer]);
    })->name('customer.show')->where('customer', '[0-9]+');

    Route::get('/servicos', function () {
        return Inertia::render('Services');
    })->name('services');

    Route::get('/categorias-servicos', function () {
        return Inertia::render('ServiceCategories');
    })->name('service-categories');

    Route::get('/categorias-despesas', function () {
        return Inertia::render('ExpenseCategories');
    })->name('expense-categories');

    Route::get('/profissionais', function () {
        return Inertia::render('Professionals');
    })->name('professionals');

    Route::get('/lancamentos', function () {
        return Inertia::render('DailyEntries');
    })->name('daily-entries');

    Route::get('/relatorios', function () {
        return Inertia::render('Reports');
    })->name('reports');

    Route::get('/billing', function () {
        return Inertia::render('Billing/Index');
    })->name('billing.index');

    Route::get('/suporte', SupportController::class)->name('support');

    Route::get('/settings', function () {
        return Inertia::render('Settings');
    })->name('settings');

    Route::get('/empresa', function () {
        return Inertia::render('Organization');
    })->name('organization');

    Route::get('/meus-dados', function () {
        return Inertia::render('MyData');
    })->name('my-data');

    Route::get('/consent-required', function () {
        return Inertia::render('ConsentRequired');
    })->name('consent-required')->middleware('auth:sanctum');
});

Route::post('/admin/impersonation/exit', [ImpersonationExitController::class, 'exit'])
    ->middleware('auth')
    ->name('admin.impersonation.exit');

Route::get('/convite/{token}', [OrganizationInvitationAcceptController::class, 'show'])
    ->middleware('signed')
    ->name('invitations.show');

Route::get('/agendar/{slug}', [PublicBookingController::class, 'show'])
    ->name('public-booking.show');
