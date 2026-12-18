<?php

namespace Tests\Integration\Activation;

use App\Domain\Imports\PrepareImportAction;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PublicCustomerIntegrationTest extends TestCase
{
    public static function races(): array
    {
        return [['public'], ['confirm']];
    }

    #[DataProvider('races')]
    public function test_public_customer_and_import_serialize_in_both_orders(string $first): void
    {
        $directory = sys_get_temp_dir().'/activation-confirm-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        touch($directory.'/db.sqlite');
        $configuration = getenv('ACTIVATION_GUARD_MYSQL_CONFIG') ? json_decode(file_get_contents(getenv('ACTIVATION_GUARD_MYSQL_CONFIG')), true) : ['driver' => 'sqlite', 'database' => $directory.'/db.sqlite', 'prefix' => '', 'busy_timeout' => 10000];
        file_put_contents($directory.'/connection.json', json_encode($configuration));
        chmod($directory.'/connection.json', 0600);
        $previousDefault = config('database.default');
        $previousTenant = TenantManager::getCurrentTenant();
        config(['database.connections.activation_confirm' => $configuration, 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $directory.'/files']);
        $processes = [];
        try {
            Artisan::call('migrate:fresh', ['--database' => 'activation_confirm', '--force' => true]);
            $org = Organization::factory()->create();
            TenantManager::setCurrentTenant($org);
            $actor = User::factory()->create();
            Professional::factory()->create(['active' => true]);
            Service::factory()->create(['active' => true, 'duration_minutes' => 60]);
            BusinessHour::factory()->create(['day_of_week' => 2, 'opens_at' => '09:00', 'closes_at' => '11:00']);
            $file = UploadedFile::fake()->createWithContent('input.csv', "name,phone,email,birth_date,notes\nAna,11999998888,,,\nBia,11988887777,,,\n");
            $batch = app(PrepareImportAction::class)->execute($actor->id, 'customers', $file);
            foreach (['public', 'confirm'] as $name) {
                $processes[$name] = new Process([PHP_BINARY, __DIR__.'/public-customer-worker.php', $directory.'/connection.json', $directory, $batch->id, (string) $actor->id, $name, $first], base_path(), ['APP_ENV' => 'testing']);
                $processes[$name]->setTimeout(25);
            }
            $second = $first === 'public' ? 'confirm' : 'public';
            $processes[$first]->start();
            $this->waitFor($directory.'/first.entered');
            $processes[$second]->start();
            $this->waitFor($directory.'/'.$second.'.attempt');
            usleep(100000);
            $this->assertTrue($processes[$second]->isRunning());
            $this->assertSame('', $processes[$second]->getOutput());
            file_put_contents($directory.'/first.release', '1');
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            }
            $result = json_decode($processes['confirm']->getOutput(), true);
            if ($first === 'public') {
                $this->assertSame(['status' => 409, 'code' => 'preview_changed'], $result);
                $this->assertSame(1, Customer::count());
            } else {
                $this->assertSame(2, $result['created']);
                $this->assertSame(2, Customer::count());
            }
            $public = json_decode($processes['public']->getOutput(), true);
            $this->assertSame(201, $public['status']);
            $this->assertSame(['id', 'appointment_date', 'starts_at', 'ends_at', 'service', 'professional'], array_keys($public['body']));
            $appointment = Appointment::firstOrFail();
            $this->assertSame($first === 'public' ? 'Public Name' : 'Ana', $appointment->customer->name);
            $this->assertSame($appointment->customer_id, CustomerConsent::firstOrFail()->customer_id);
            $this->assertSame(1, Appointment::count());
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            Artisan::call('db:wipe', ['--database' => 'activation_confirm', '--force' => true]);
            DB::purge('activation_confirm');
            config(['database.default' => $previousDefault]);
            if ($previousTenant !== null) {
                TenantManager::setCurrentTenant($previousTenant);
            } else {
                TenantManager::clearCurrentTenant();
            }
            File::deleteDirectory($directory);
        }
    }

    private function waitFor(string $path): void
    {
        $deadline = microtime(true) + 15;
        while (! file_exists($path)) {
            if (microtime(true) > $deadline) {
                $this->fail('barrier timeout: '.basename($path));
            }
            usleep(10000);
        }
    }
}
