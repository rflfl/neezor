<?php

use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\ImportOperationException;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Events\AppointmentCreated;
use App\Http\Controllers\PublicBookingController;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $config, $directory, $id, $actor, $mode, $first] = $argv;
config(['database.connections.activation_confirm' => json_decode(file_get_contents($config), true), 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $directory.'/files']);
$org = Organization::firstOrFail();
TenantManager::setCurrentTenant($org);
Event::fake([AppointmentCreated::class]);
if ($mode === $first) {
    $entered = false;
    Customer::creating(function () use (&$entered, $directory, $org): void {
        if ($entered) {
            return;
        }
        $entered = true;
        if (! OrganizationWriteGuard::isActive($org->id)) {
            throw new RuntimeException('public_customer_without_guard');
        }
        file_put_contents($directory.'/first.entered', '1');
        $deadline = microtime(true) + 15;
        while (! file_exists($directory.'/first.release')) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('barrier_timeout');
            }
            usleep(10000);
        }
    });
}
file_put_contents($directory.'/'.$mode.'.attempt', '1');
if ($mode === 'public') {
    $request = Request::create('/', 'POST', ['service_id' => Service::firstOrFail()->id, 'professional_id' => Professional::firstOrFail()->id, 'date' => now()->next(Carbon::TUESDAY)->toDateString(), 'starts_at' => '09:00', 'name' => 'Public Name', 'phone' => '+55 (11) 99999-8888', 'email' => 'public@example.test', 'consent' => true]);
    $response = app(PublicBookingController::class)->store($request, $org->slug);
    Event::assertDispatched(AppointmentCreated::class, fn () => ! OrganizationWriteGuard::isActive($org->id));
    echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getData(true)]);
} else {
    try {
        echo json_encode(app(ConfirmImportAction::class)->execute($id, 1, (int) $actor));
    } catch (ImportOperationException $exception) {
        echo json_encode(['status' => $exception->getStatusCode(), 'code' => $exception->errorCode]);
    }
}
