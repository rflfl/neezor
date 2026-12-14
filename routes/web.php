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
use Illuminate\Support\Facades\View;
use Inertia\Inertia;

Route::get('/', function () {
    $plans = Plan::active()->orderBy('price_cents')->get();
    $faqItems = config('landing.faq');
    $trialDays = config('landing.trial_days');

    // Rendered without Inertia SSR, so crawlers/social bots that don't execute JS
    // only ever see what's in the initial HTML — share the SEO-critical data
    // (JSON-LD, trial length) with the blade view instead of relying on Vue's <Head>.
    View::share('landingTrialDays', $trialDays);
    View::share('landingSchema', [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'SoftwareApplication',
                'name' => 'Neezor',
                'applicationCategory' => 'BusinessApplication',
                'description' => 'Neezor é o sistema completo para gestão de salão de beleza. Controle agenda, clientes, caixa, comissões e lucro mensal em uma plataforma simples e moderna.',
                'operatingSystem' => 'Web',
                'offers' => $plans->first() ? [
                    '@type' => 'Offer',
                    'price' => number_format($plans->first()->price_cents / 100, 2, '.', ''),
                    'priceCurrency' => 'BRL',
                ] : null,
            ],
            [
                '@type' => 'FAQPage',
                'mainEntity' => collect($faqItems)->map(fn (array $item) => [
                    '@type' => 'Question',
                    'name' => $item['question'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $item['answer'],
                    ],
                ])->values()->all(),
            ],
        ],
    ]);

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'trialDays' => $trialDays,
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'plans' => $plans->map(fn (Plan $plan) => [
            'slug' => $plan->slug,
            'name' => $plan->name,
            'description' => $plan->description,
            'price_cents' => $plan->price_cents,
            'trial_days' => $plan->trial_days,
            'max_professionals' => $plan->features['max_professionals'] ?? null,
        ]),
        'faqItems' => $faqItems,
    ]);
})->name('welcome');

Route::get('/sitemap.xml', function () {
    $urls = [
        ['loc' => url('/'), 'changefreq' => 'weekly', 'priority' => '1.0'],
        ['loc' => url('/register'), 'changefreq' => 'monthly', 'priority' => '0.5'],
        ['loc' => url('/login'), 'changefreq' => 'monthly', 'priority' => '0.3'],
    ];

    return response()
        ->view('sitemap', ['urls' => $urls])
        ->header('Content-Type', 'application/xml');
})->name('sitemap');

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
