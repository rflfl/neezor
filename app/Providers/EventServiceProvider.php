<?php

namespace App\Providers;

use App\Events\AppointmentCreated;
use App\Events\AppointmentStatusUpdated;
use App\Events\CashRegisterClosed;
use App\Events\CashRegisterOpened;
use App\Listeners\SendAppointmentConfirmation;
use App\Listeners\SendAppointmentStatusNotification;
use App\Listeners\SendCashRegisterClosedSummary;
use App\Listeners\SendCashRegisterOpenedNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        AppointmentCreated::class => [
            SendAppointmentConfirmation::class,
        ],
        AppointmentStatusUpdated::class => [
            SendAppointmentStatusNotification::class,
        ],
        CashRegisterOpened::class => [
            SendCashRegisterOpenedNotification::class,
        ],
        CashRegisterClosed::class => [
            SendCashRegisterClosedSummary::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
