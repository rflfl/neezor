<?php

use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\ImportOperationException;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Events\AppointmentCreated;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Admin\Billing\PlanController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Requests\Admin\Billing\UpdatePlanRequest;
use App\Http\Requests\Admin\ExtendTrialRequest;
use App\Jobs\ReconcileAsaasRowJob;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationActivation;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $directory, $name, $payload] = $argv;
$job = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
config(['database.connections.activation_confirm' => json_decode(file_get_contents($directory.'/connection.json'), true), 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $directory.'/files']);
$organization = isset($job['organization']) ? Organization::findOrFail($job['organization']) : Organization::firstOrFail();
TenantManager::setCurrentTenant($organization);
Auth::login(User::findOrFail($job['actor']));
Event::fake([AppointmentCreated::class]);

// Signals the exact moment this process asks for the organization lock, not its boot.
$barrier = function (string $signal) use ($directory, $name): void {
    file_put_contents($directory.'/'.$name.'.'.$signal, '1');
    $deadline = microtime(true) + 15;
    while (! file_exists($directory.'/release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('barrier_timeout');
        }
        usleep(10000);
    }
};
$lockRequests = 0;
DB::connection()->beforeExecuting(function (string $sql) use (&$lockRequests, $directory, $name, $job, $barrier): void {
    if (preg_match('/^update [`"]organizations[`"] set [`"]id[`"] = id/i', $sql)) {
        file_put_contents($directory.'/'.$name.'.attempt', '1');
        // The first request is the quota; before the second one the import was already read as ready.
        if (++$lockRequests === 2 && ($job['pause_after_read'] ?? false)) {
            $barrier('read');
        }
    }
});

// Plan locks are a separate step from the organization lock, only observable where rows are locked.
DB::connection()->beforeExecuting(function (string $sql) use ($directory, $name): void {
    if (preg_match('/ from [`"]plans[`"] .*(for update|lock in share mode|for share)$/is', $sql)) {
        file_put_contents($directory.'/'.$name.'.plan', '1');
    }
});
Event::listen(TransactionRolledBack::class, function () use ($directory, $name): void {
    file_put_contents($directory.'/'.$name.'.rollbacks', '1', FILE_APPEND);
});

$writes = 0;
$observe = function () use (&$writes, $job, $barrier, $organization): void {
    if (! OrganizationWriteGuard::isActive($organization->id)) {
        throw new RuntimeException('catalog_write_without_guard');
    }
    $writes++;
    if ($writes === 1 && ($job['hold'] ?? false)) {
        $barrier('entered');
    }
    if ($writes === 2 && ($job['fail_second'] ?? false)) {
        throw new RuntimeException('second_insert_failed');
    }
};
foreach ([Customer::class, Service::class] as $model) {
    $model::creating($observe);
    $model::updating($observe);
    $model::deleting($observe);
}
// Billing holders pause after their first row change, so they own a write lock in both databases.
$billingObserve = function () use (&$writes, $job, $barrier): void {
    if (++$writes === 1 && ($job['hold'] ?? false)) {
        $barrier('entered');
    }
};
if (in_array($job['type'], ['activation_backfill', 'activation_record', 'cancel', 'resume', 'reconcile', 'expire_trial', 'extend_trial', 'plan_edit', 'start_trial', 'change_plan', 'scheduler'], true)) {
    Plan::updated($billingObserve);
    OrganizationActivation::created($billingObserve);
    OrganizationActivation::updated($billingObserve);
    ($job['before_insert'] ?? false) ? Subscription::creating($billingObserve) : Subscription::created($billingObserve);
    Subscription::updated($billingObserve);
    Http::preventStrayRequests();
}
$provider = fn () => $job['provider'] === 'manual' ? app(ManualBillingProvider::class) : new AsaasBillingProvider(app(AuditLogger::class), new AsaasClient('https://example.invalid', 'fake-key'));

try {
    if ($job['type'] === 'plan_edit') {
        Gate::define('access-admin', fn ($user = null) => true);
        $request = new class extends UpdatePlanRequest
        {
            public array $input = [];

            public function validated($key = null, $default = null)
            {
                return $this->input;
            }
        };
        $request->input = ['features' => ['max_services' => $job['cap']]];
        $plan = Plan::findOrFail($job['plan']);
        file_put_contents($directory.'/'.$name.'.attempt', '1');
        app(PlanController::class)->update($request, $plan);
        $result = ['plan' => $plan->id];
    } elseif ($job['type'] === 'cancel') {
        $result = ['status' => $provider()->cancel($organization)->status];
    } elseif ($job['type'] === 'activation_backfill') {
        TenantManager::clearCurrentTenant();
        (require dirname(__DIR__, 3).'/database/migrations/2026_12_18_000002_backfill_organization_activation.php')->up();
        $result = ['done' => true];
    } elseif ($job['type'] === 'activation_record') {
        app(OrganizationWriteGuard::class)->run($organization->id, fn () => OrganizationActivation::updateOrCreate([], ['first_completion_state' => 'recorded', 'first_completed_at' => '2026-12-10 14:30:00', 'first_appointment_id' => $job['appointment']]));
        $result = ['done' => true];
    } elseif ($job['type'] === 'resume') {
        $result = ['status' => $provider()->resume($organization)->status];
    } elseif ($job['type'] === 'reconcile') {
        TenantManager::clearCurrentTenant();
        Http::fake(['*' => Http::response(['id' => 'sub_race', 'status' => 'INACTIVE'])]);
        $subscription = Subscription::withoutGlobalScopes()->where('organization_id', $organization->id)->sole();
        (new ReconcileAsaasRowJob($subscription->id))->handle(new AsaasClient('https://example.invalid', 'fake-key'), app(AuditLogger::class));
        $result = ['status' => $subscription->fresh()->status];
    } elseif ($job['type'] === 'expire_trial') {
        TenantManager::clearCurrentTenant();
        $result = ['exit' => Artisan::call('subscriptions:expire-trials')];
    } elseif ($job['type'] === 'extend_trial') {
        Gate::define('access-admin', fn ($user = null) => true);
        TenantManager::clearCurrentTenant();
        $request = new class extends ExtendTrialRequest
        {
            public function validated($key = null, $default = null)
            {
                return ['days' => 5, 'reason' => 'race'];
            }
        };
        $result = ['status' => app(TenantController::class)->extendTrial($organization, $request)->getStatusCode()];
    } elseif ($job['type'] === 'start_trial') {
        $result = ['plan' => $provider()->startTrial($organization, Plan::findOrFail($job['plan']), now()->addDays(7))->plan_id];
    } elseif ($job['type'] === 'change_plan') {
        $changed = $provider()->changePlan($organization, Plan::findOrFail($job['plan']));
        $result = ['plan' => $changed->plan_id, 'scheduled' => $changed->scheduled_plan_id];
    } elseif ($job['type'] === 'scheduler') {
        TenantManager::clearCurrentTenant();
        $result = ['exit' => Artisan::call('subscriptions:apply-scheduled-plan-changes')];
    } elseif ($job['type'] === 'confirm') {
        $result = ['status' => 200, 'body' => app(ConfirmImportAction::class)->execute($job['batch'], $job['revision'] ?? 1, $job['actor'])];
    } else {
        $request = Request::create('/', 'POST', $job['values'] ?? []);
        if ($job['type'] === 'public') {
            $response = app(PublicBookingController::class)->store($request, $organization->slug);
        } else {
            $model = $job['entity'] === 'customers' ? Customer::class : Service::class;
            $controller = app($job['entity'] === 'customers' ? CustomerController::class : ServiceController::class);
            $response = match ($job['operation']) {
                'create' => $controller->store($request),
                'update' => $controller->update($request, $model::findOrFail($job['id'])),
                'delete' => $controller->destroy($model::findOrFail($job['id'])),
            };
        }
        $result = ['status' => $response->getStatusCode()];
    }
} catch (ImportOperationException $exception) {
    $result = ['status' => $exception->getStatusCode(), 'code' => $exception->errorCode];
} catch (PlanLimitExceededException) {
    $result = ['code' => 'plan_limit_exceeded'];
}
echo json_encode($result);
