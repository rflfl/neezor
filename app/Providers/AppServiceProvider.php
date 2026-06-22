<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\CashRegister;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Policies\AppointmentPolicy;
use App\Policies\BillingPolicy;
use App\Policies\CashRegisterPolicy;
use App\Policies\CashTransactionPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DailyServiceEntryPolicy;
use App\Policies\ExpenseCategoryPolicy;
use App\Policies\MonthlyExpensePolicy;
use App\Policies\ProfessionalPolicy;
use App\Policies\ServiceCategoryPolicy;
use App\Policies\ServicePolicy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(Professional::class, ProfessionalPolicy::class);
        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(CashRegister::class, CashRegisterPolicy::class);
        Gate::policy(DailyServiceEntry::class, DailyServiceEntryPolicy::class);
        Gate::policy(CashTransaction::class, CashTransactionPolicy::class);
        Gate::policy(MonthlyExpense::class, MonthlyExpensePolicy::class);
        Gate::policy(Organization::class, BillingPolicy::class);
        Gate::policy(ServicePackagePurchase::class, ServicePackagePurchasePolicy::class);
        Gate::policy(ServicePackageTemplate::class, ServicePackageTemplatePolicy::class);
        Gate::policy(ServiceCategory::class, ServiceCategoryPolicy::class);
        Gate::policy(ExpenseCategory::class, ExpenseCategoryPolicy::class);

        Gate::define('access-admin', function (User $user) {
            return $user->is_super_admin;
        });

        $this->registerSecurityAuditLogging();

        $this->registerCollectionMacros();
    }

    private function registerCollectionMacros(): void
    {
        Collection::macro('loadSessionNumbers', function (): Collection {
            $seriesIds = $this->pluck('series_id')->filter()->unique()->values();

            if ($seriesIds->isEmpty()) {
                foreach ($this as $appointment) {
                    $appointment->setAttribute('session_number', null);
                    $appointment->setAttribute('sessions_total', null);
                }

                return $this;
            }

            $grouped = Appointment::query()
                ->whereIn('series_id', $seriesIds)
                ->orderBy('appointment_date')
                ->orderBy('starts_at')
                ->orderBy('id')
                ->select('id', 'series_id')
                ->get()
                ->groupBy('series_id')
                ->map(fn ($group) => $group->pluck('id')->values());

            $seriesTotals = Appointment::query()
                ->whereIn('series_id', $seriesIds)
                ->select('series_id', DB::raw('count(*) as total'))
                ->groupBy('series_id')
                ->pluck('total', 'series_id');

            foreach ($this as $appointment) {
                if (! $appointment->series_id) {
                    $appointment->setAttribute('session_number', null);
                    $appointment->setAttribute('sessions_total', null);

                    continue;
                }

                $orderedIds = $grouped->get($appointment->series_id, collect())->values();
                $position = $orderedIds->search($appointment->id);
                $appointment->setAttribute(
                    'session_number',
                    $position === false ? null : $position + 1,
                );
                $appointment->setAttribute(
                    'sessions_total',
                    (int) ($seriesTotals->get($appointment->series_id) ?? 0),
                );
            }

            return $this;
        });

        Collection::macro('loadHasConflict', function (): Collection {
            $seriesAppointments = $this->filter(
                fn (Appointment $a) => $a->series_id !== null
                    && ! in_array($a->status, ['cancelled', 'no_show'], true),
            );

            if ($seriesAppointments->isEmpty()) {
                foreach ($this as $appointment) {
                    $appointment->setAttribute('has_conflict', false);
                }

                return $this;
            }

            $ids = $seriesAppointments->pluck('id')->values();

            $conflictingIds = Appointment::query()
                ->whereIn('appointments.id', $ids)
                ->whereExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('appointments as o')
                        ->whereColumn('o.organization_id', 'appointments.organization_id')
                        ->whereColumn('o.professional_id', 'appointments.professional_id')
                        ->whereColumn('o.appointment_date', 'appointments.appointment_date')
                        ->whereColumn('o.starts_at', 'appointments.starts_at')
                        ->whereColumn('o.id', '!=', 'appointments.id')
                        ->whereNull('o.deleted_at')
                        ->whereNotIn('o.status', ['cancelled', 'no_show']);
                })
                ->pluck('appointments.id')
                ->all();

            $conflictSet = array_flip($conflictingIds);

            foreach ($this as $appointment) {
                if (! $appointment->series_id) {
                    $appointment->setAttribute('has_conflict', false);

                    continue;
                }
                $hasConflict = isset($conflictSet[$appointment->id]);
                $appointment->setAttribute('has_conflict', $hasConflict);
            }

            return $this;
        });
    }

    private function registerSecurityAuditLogging(): void
    {
        Gate::after(function ($user, $ability, $result, $arguments) {
            if (! $result) {
                $resource = $arguments[0] ?? 'unknown';
                $resourceId = is_object($resource) ? ($resource->id ?? 'class') : $resource;
                $resourceClass = is_object($resource) ? get_class($resource) : 'unknown';

                Log::channel('security')->warning('Authorization denied', [
                    'user_id' => $user?->id,
                    'ability' => $ability,
                    'resource_class' => $resourceClass,
                    'resource_id' => $resourceId,
                    'ip' => request()->ip(),
                    'url' => request()->url(),
                    'method' => request()->method(),
                ]);
            }
        });
    }
}
