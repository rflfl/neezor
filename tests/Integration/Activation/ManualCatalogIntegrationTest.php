<?php

namespace Tests\Integration\Activation;

use App\Domain\Imports\PrepareImportAction;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ManualCatalogIntegrationTest extends TestCase
{
    public static function races(): array
    {
        return [['customers', 'create', 409], ['customers', 'update', 409], ['customers', 'delete', 200], ['services', 'create', 409], ['services', 'update', 409], ['services', 'delete', 200]];
    }

    #[DataProvider('races')]
    public function test_manual_writes_serialize_with_import(string $entity, string $operation, int $status): void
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
            Auth::login($actor);
            $model = $entity === 'customers' ? Customer::class : Service::class;
            if ($entity === 'services') {
                Plan::create(['name' => 'Catalog', 'slug' => 'catalog', 'price_cents' => 0, 'features' => ['max_services' => 2]]);
                $org->update(['plan' => 'catalog']);
            }
            if ($operation !== 'create') {
                $model::factory()->create($entity === 'customers' ? ['name' => 'Old', 'phone' => $operation === 'delete' ? '11999998888' : '11977776666'] : ['name' => $operation === 'delete' ? 'Corte' : 'Old']);
            }
            $content = $entity === 'customers' ? "name,phone,email,birth_date,notes\nAna,11999998888,,,\nBia,11988887777,,,\n" : "name,duration,price,professional_percentage,salon_percentage\nCorte,30,40,40,60\nCor,30,50,40,60\n";
            $file = UploadedFile::fake()->createWithContent('input.csv', $content);
            $batch = app(PrepareImportAction::class)->execute($actor->id, $entity, $file);
            foreach (['manual', 'confirm'] as $name) {
                $processes[$name] = new Process([PHP_BINARY, __DIR__.'/catalog-worker.php', $directory.'/connection.json', $directory, $batch->id, (string) $actor->id, $name, $entity, $operation], base_path(), ['APP_ENV' => 'testing']);
                $processes[$name]->setTimeout(25);
            }
            $processes['manual']->start();
            $this->waitFor($directory.'/manual.entered');
            $processes['confirm']->start();
            $this->waitFor($directory.'/confirm.attempt');
            usleep(100000);
            $this->assertTrue($processes['confirm']->isRunning());
            $this->assertSame('', $processes['confirm']->getOutput());
            file_put_contents($directory.'/manual.release', '1');
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            }
            $result = json_decode($processes['confirm']->getOutput(), true);
            if ($status === 409) {
                $this->assertSame(['status' => 409, 'code' => 'preview_changed'], $result);
                $this->assertSame('stale', $batch->fresh()->state);
                $this->assertSame(1, $model::count());
            } else {
                $this->assertSame(1, $result['created']);
                $this->assertSame(1, $result['duplicates']);
                $this->assertSame('confirmed', $batch->fresh()->state);
                $this->assertSame(1, $model::count());
                $this->assertSame(2, $model::withTrashed()->count());
            }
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
