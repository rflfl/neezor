<?php

use App\Http\Controllers\Admin\ImpersonationExitController;
use App\Http\Controllers\SupportController;
use App\Http\Middleware\TenantMiddleware;
use App\Models\Customer;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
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

    Route::get('/clientes/{id}', function (Customer $customer) {
        return Inertia::render('Customer', ['customer' => $customer]);
    })->name('customer.show')->where('id', '[0-9]+');

    Route::get('/servicos', function () {
        return Inertia::render('Services');
    })->name('services');

    Route::get('/categorias-servicos', function () {
        return Inertia::render('ServiceCategories');
    })->name('service-categories');

    Route::get('/categorias-despesas', function () {
        return Inertia::render('ExpenseCategories');
    })->name('expense-categories');

    Route::get('/caixa', function () {
        return Inertia::render('CashRegister');
    })->name('cash-register');

    Route::get('/caixa/transacoes/{type}', function (string $type) {
        return Inertia::render('CashTransactions', ['type' => $type]);
    })->whereIn('type', ['entrada', 'saida', 'sangria', 'suprimento'])->name('cash-transactions');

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

    Route::get('/pacotes', function () {
        return Inertia::render('Packages');
    })->name('packages');

    Route::get('/suporte', SupportController::class)->name('support');

    Route::get('/settings', function () {
        return Inertia::render('Settings');
    })->name('settings');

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
