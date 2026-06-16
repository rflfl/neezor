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
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Policies\AppointmentPolicy;
use App\Policies\CashRegisterPolicy;
use App\Policies\CashTransactionPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DailyServiceEntryPolicy;
use App\Policies\ExpenseCategoryPolicy;
use App\Policies\MonthlyExpensePolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\ProfessionalPolicy;
use App\Policies\ServiceCategoryPolicy;
use App\Policies\ServicePackagePurchasePolicy;
use App\Policies\ServicePackageTemplatePolicy;
use App\Policies\ServicePolicy;
use Illuminate\Database\Eloquent\Collection;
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
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(ServicePackagePurchase::class, ServicePackagePurchasePolicy::class);
        Gate::policy(ServicePackageTemplate::class, ServicePackageTemplatePolicy::class);
        Gate::policy(ServiceCategory::class, ServiceCategoryPolicy::class);
        Gate::policy(ExpenseCategory::class, ExpenseCategoryPolicy::class);

        $this->registerSecurityAuditLogging();

        $this->registerCollectionMacros();
    }

    private function registerCollectionMacros(): void
    {
        Collection::macro('loadSessionNumbers', function (): Collection {
            $purchaseIds = $this->pluck('package_purchase_id')->filter()->unique()->values();

            if ($purchaseIds->isEmpty()) {
                return $this;
            }

            $purchases = ServicePackagePurchase::query()
                ->whereIn('id', $purchaseIds)
                ->get()
                ->keyBy('id');

            $grouped = Appointment::query()
                ->whereIn('package_purchase_id', $purchaseIds)
                ->orderBy('appointment_date')
                ->orderBy('starts_at')
                ->orderBy('id')
                ->pluck('id', 'package_purchase_id')
                ->groupBy('package_purchase_id');

            foreach ($this as $appointment) {
                if (! $appointment->package_purchase_id) {
                    continue;
                }

                $orderedIds = $grouped->get($appointment->package_purchase_id, collect())->values();
                $position = $orderedIds->search($appointment->id);
                $appointment->setAttribute(
                    'session_number',
                    $position === false ? null : $position + 1,
                );

                $purchase = $purchases->get($appointment->package_purchase_id);
                $appointment->setAttribute(
                    'sessions_total',
                    $purchase?->sessions_total,
                );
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
