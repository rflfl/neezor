<?php

use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\ImportOperationException;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ServiceController;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $config, $directory, $id, $actor, $mode, $entity, $operation] = $argv;
config(['database.connections.activation_confirm' => json_decode(file_get_contents($config), true), 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $directory.'/files']);
$organization = Organization::firstOrFail();
TenantManager::setCurrentTenant($organization);
Auth::login(User::findOrFail($actor));
file_put_contents($directory.'/'.$mode.'.attempt', '1');
if ($mode === 'manual') {
    $model = $entity === 'customers' ? Customer::class : Service::class;
    $event = match ($operation) {
        'create' => 'creating', 'update' => 'updating', 'delete' => 'deleting'
    };
    $model::$event(function () use ($directory, $organization): void {
        if (! OrganizationWriteGuard::isActive($organization->id)) {
            throw new RuntimeException('catalog_write_without_guard');
        }
        file_put_contents($directory.'/manual.entered', '1');
        $deadline = microtime(true) + 15;
        while (! file_exists($directory.'/manual.release')) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('barrier_timeout');
            }
            usleep(10000);
        }
    });
    $controller = app($entity === 'customers' ? CustomerController::class : ServiceController::class);
    $values = $entity === 'customers' ? ['name' => 'Manual', 'phone' => '11999998888'] : ['name' => $operation === 'create' ? 'Extra' : 'Corte', 'duration_minutes' => 30, 'price' => 40, 'professional_percentage' => 40, 'salon_percentage' => 60];
    $request = Request::create('/', 'POST', $values);
    $result = match ($operation) {
        'create' => $controller->store($request),
        'update' => $controller->update($request, $model::firstOrFail()),
        'delete' => $controller->destroy($model::firstOrFail()),
    };
    echo json_encode(['status' => $result->getStatusCode()]);
} else {
    try {
        echo json_encode(app(ConfirmImportAction::class)->execute($id, 1, (int) $actor));
    } catch (ImportOperationException $exception) {
        echo json_encode(['status' => $exception->getStatusCode(), 'code' => $exception->errorCode]);
    }
}
