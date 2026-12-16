<?php

use App\Domain\Imports\ImportAttemptQuota;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Http\Controllers\Admin\Billing\PlanController;
use App\Http\Requests\Admin\Billing\UpdatePlanRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $database, $directory, $name] = $argv;
config(['database.connections.activation_guard' => json_decode(file_get_contents($database), true)]);
$tenant = new Organization;
$tenant->id = 1;
$tenant->setConnection('activation_guard');
TenantManager::setCurrentTenant($tenant);
if ($name === 'planHolder') {
    DB::connection('activation_guard')->transaction(function ($connection) use ($directory): void {
        $connection->table('plans')->where('id', 2)->sharedLock()->first();
        file_put_contents($directory.'/holder.entered', '1');
        $deadline = microtime(true) + 10;
        while (! file_exists($directory.'/holder.release')) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('barrier_timeout');
            }
            usleep(10000);
        }
    });
    exit;
}
if ($name === 'planEditor') {
    config(['database.default' => 'activation_guard']);
    Gate::define('access-admin', fn ($user = null) => true);
    $request = new class extends UpdatePlanRequest
    {
        public function validated($key = null, $default = null)
        {
            return ['features' => ['max_services' => 9]];
        }
    };
    $plan = Plan::on('activation_guard')->findOrFail(2);
    file_put_contents($directory.'/planEditor.attempt', '1');
    $connection = DB::connection('activation_guard');
    $connection->enableQueryLog();
    app(PlanController::class)->update($request, $plan);
    file_put_contents($directory.'/planEditor.queries', json_encode($connection->getQueryLog()));
    $connection->disableQueryLog();
    echo json_encode(['plan_id' => 1, 'fallback' => Organization::on('activation_guard')->findOrFail(1)->plan]);
    exit;
}
if (str_starts_with($name, 'scheduler')) {
    config(['database.default' => 'activation_guard']);
    file_put_contents($directory.'/'.$name.'.attempt', '1');
    $exit = Artisan::call('subscriptions:apply-scheduled-plan-changes');
    $row = DB::table('subscriptions')->first();
    echo json_encode(['exit' => $exit, 'plan_id' => (int) $row->plan_id, 'fallback' => Organization::on('activation_guard')->findOrFail(1)->plan, 'scheduled' => $row->scheduled_plan_id]);
    exit;
}
if (in_array($name, ['manual', 'asaas'], true)) {
    config(['database.default' => 'activation_guard']);
    Http::preventStrayRequests();
    file_put_contents($directory.'/'.$name.'.attempt', '1');
    $plan = Plan::on('activation_guard')->findOrFail(2);
    $provider = $name === 'manual' ? app(ManualBillingProvider::class) : new AsaasBillingProvider(app(AuditLogger::class), new AsaasClient('https://example.invalid', 'fake-key'));
    $result = $provider->changePlan($tenant, $plan);
    echo json_encode(['plan_id' => $result->plan_id, 'fallback' => Organization::on('activation_guard')->findOrFail(1)->plan]);
    exit;
}
if (str_starts_with($name, 'quota')) {
    try {
        (new ImportAttemptQuota(new OrganizationWriteGuard))->admit(1, 1, 'upload');
        echo 'admitted';
    } catch (TooManyRequestsHttpException $exception) {
        echo 'rejected';
    }
    exit;
}
file_put_contents($directory.'/'.$name.'.attempt', '1');
$result = (new OrganizationWriteGuard)->run(1, function ($organization, $connection) use ($directory, $name) {
    $seen = (int) $connection->table('organizations')->where('id', 1)->value('value');
    file_put_contents($directory.'/'.$name.'.entered', '1');
    $deadline = microtime(true) + 10;
    while (! file_exists($directory.'/'.$name.'.release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('barrier_timeout');
        }
        usleep(10000);
    }
    $connection->table('organizations')->where('id', 1)->update(['value' => $seen + 1]);

    return $seen;
});
echo json_encode(['seen' => $result]);
