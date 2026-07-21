<?php

namespace App\Providers;

use App\Events\AppointmentCreated;
use App\Events\AppointmentStatusUpdated;
use App\Listeners\NotifyAdminsOfAppointmentCancellation;
use App\Listeners\NotifyAdminsOfNewAppointment;
use App\Listeners\SendAppointmentConfirmation;
use App\Listeners\SendAppointmentStatusNotification;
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
            NotifyAdminsOfNewAppointment::class,
        ],
        AppointmentStatusUpdated::class => [
            SendAppointmentStatusNotification::class,
            NotifyAdminsOfAppointmentCancellation::class,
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
