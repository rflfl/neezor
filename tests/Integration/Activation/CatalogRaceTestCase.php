<?php

namespace Tests\Integration\Activation;

use App\Domain\Imports\PrepareImportAction;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Real processes and connections: holders own their locks while every contender waits for them. */
abstract class CatalogRaceTestCase extends TestCase
{
    protected string $directory;

    protected ?string $previousDefault = null;

    protected ?Organization $previousTenant = null;

    protected Organization $salon;

    protected User $actor;

    /** @var array<string, Process> */
    protected array $processes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/activation-catalog-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        touch($this->directory.'/db.sqlite');
        $configuration = getenv('ACTIVATION_GUARD_MYSQL_CONFIG') ? json_decode(file_get_contents(getenv('ACTIVATION_GUARD_MYSQL_CONFIG')), true) : ['driver' => 'sqlite', 'database' => $this->directory.'/db.sqlite', 'prefix' => '', 'busy_timeout' => 10000];
        file_put_contents($this->directory.'/connection.json', json_encode($configuration));
        chmod($this->directory.'/connection.json', 0600);
        $this->previousTenant = TenantManager::getCurrentTenant();
        $this->previousDefault = config('database.default');
        config(['database.connections.activation_confirm' => $configuration, 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $this->directory.'/files']);
        Artisan::call('migrate:fresh', ['--database' => 'activation_confirm', '--force' => true]);
        $this->salon = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->salon);
        $this->actor = User::factory()->create();
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->processes as $process) {
                $process->stop();
            }
            if ($this->previousDefault !== null) {
                Artisan::call('db:wipe', ['--database' => 'activation_confirm', '--force' => true]);
                DB::purge('activation_confirm');
                config(['database.default' => $this->previousDefault]);
            }
            if ($this->previousTenant !== null) {
                TenantManager::setCurrentTenant($this->previousTenant);
            } else {
                TenantManager::clearCurrentTenant();
            }
            File::deleteDirectory($this->directory);
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param  array<string, array>  $holder  jobs paused inside their first write; more than one only when they do not exclude each other
     * @param  array<string, array>  $contenders
     * @param  list<string>  $planWaiters  contenders that must be waiting for the plan row itself
     * @return array<string, array>
     */
    protected function race(array $holder, array $contenders, array $planWaiters = []): array
    {
        File::delete($this->directory.'/release');
        $running = [];
        foreach ($holder as $name => $job) {
            $running[$name] = $this->start($name, ['hold' => true] + $job);
            $this->waitFor($name, 'entered');
        }
        foreach ($contenders as $name => $job) {
            $running[$name] = $this->start($name, $job);
        }
        if ($holder !== []) {
            foreach (array_keys($contenders) as $name) {
                $this->waitFor($name, 'attempt');
            }
            if (DB::connection()->getDriverName() === 'mysql') {
                // SQLite serializes the whole database, so there the wait happens before reaching the plan.
                foreach ($planWaiters as $name) {
                    $this->waitFor($name, 'plan');
                }
            }
            usleep(100000);
            foreach (array_keys($contenders) as $name) {
                $this->assertTrue($running[$name]->isRunning(), $name.' did not wait for the organization lock');
                $this->assertSame('', $running[$name]->getOutput());
            }
            file_put_contents($this->directory.'/release', '1');
        }
        $results = [];
        foreach ($running as $name => $process) {
            $this->assertSame(0, $process->wait(), $name.': '.$process->getErrorOutput().$process->getOutput());
            $results[$name] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        }

        return $results;
    }

    protected function start(string $name, array $job): Process
    {
        $process = new Process([PHP_BINARY, __DIR__.'/catalog-concurrency-worker.php', $this->directory, $name, json_encode($job)], base_path(), ['APP_ENV' => 'testing']);
        $process->setTimeout(25);
        $process->start();

        return $this->processes[$name] = $process;
    }

    protected function waitFor(string $name, string $signal): void
    {
        $deadline = microtime(true) + 15;
        while (! file_exists($this->directory.'/'.$name.'.'.$signal)) {
            if (microtime(true) > $deadline || ! $this->processes[$name]->isRunning()) {
                $this->fail('barrier not reached: '.$name.'.'.$signal.' '.$this->processes[$name]->getErrorOutput().$this->processes[$name]->getOutput());
            }
            usleep(10000);
        }
    }

    protected function confirm(ImportBatch $batch, ?User $actor = null): array
    {
        return ['type' => 'confirm', 'batch' => $batch->id, 'revision' => $batch->revision, 'actor' => ($actor ?? $this->actor)->id];
    }

    protected function prepareCustomers(string ...$rows): ImportBatch
    {
        return $this->prepare('customers', "name,phone,email,birth_date,notes\n".implode("\n", $rows)."\n");
    }

    protected function prepareServices(string ...$names): ImportBatch
    {
        return $this->prepare('services', "name,duration,price,professional_percentage,salon_percentage\n".implode('', array_map(fn ($name) => $name.",30,40,40,60\n", $names)));
    }

    protected function prepare(string $entity, string $content): ImportBatch
    {
        return app(PrepareImportAction::class)->execute($this->actor->id, $entity, UploadedFile::fake()->createWithContent('input.csv', $content));
    }

    protected function capServices(int $cap): void
    {
        Plan::create(['name' => 'Catalog', 'slug' => 'catalog', 'price_cents' => 0, 'features' => ['max_services' => $cap]]);
        $this->salon->update(['plan' => 'catalog']);
    }

    protected function names(string $model): array
    {
        return $model::orderBy('name')->pluck('name')->all();
    }
}
