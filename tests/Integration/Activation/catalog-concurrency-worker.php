<?php

use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\ImportOperationException;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Events\AppointmentCreated;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\PublicBookingController;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $directory, $name, $payload] = $argv;
$job = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
config(['database.connections.activation_confirm' => json_decode(file_get_contents($directory.'/connection.json'), true), 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $directory.'/files']);
$organization = Organization::firstOrFail();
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

try {
    if ($job['type'] === 'confirm') {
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
