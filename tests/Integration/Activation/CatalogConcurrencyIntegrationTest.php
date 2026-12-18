<?php

namespace Tests\Integration\Activation;

use App\Domain\Imports\PrepareImportAction;
use App\Domain\Imports\RefreshImportAction;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Real processes and connections: a holder owns the organization lock while every contender waits for it. */
class CatalogConcurrencyIntegrationTest extends TestCase
{
    private const ANA = 'Ana,11999998888,,,';

    private const BIA = 'Bia,11988887777,,,';

    private const CAIO = 'Caio,11977776666,,,';

    private string $directory;

    private ?string $previousDefault = null;

    private ?Organization $previousTenant = null;

    private Organization $salon;

    private User $actor;

    /** @var array<string, Process> */
    private array $processes = [];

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

    public static function bothOrders(): array
    {
        return ['first import wins' => [0, 1], 'second import wins' => [1, 0]];
    }

    #[DataProvider('bothOrders')]
    public function test_overlapping_imports_never_duplicate_and_loser_must_review_again(int $winner, int $loser): void
    {
        $batches = [$this->prepareCustomers(self::ANA, self::BIA), $this->prepareCustomers(self::BIA, self::CAIO)];

        $results = $this->race(['winner' => $this->confirm($batches[$winner])], ['loser' => $this->confirm($batches[$loser])]);

        $this->assertSame([2, 0], [$results['winner']['body']['created'], $results['winner']['body']['duplicates']]);
        $this->assertSame(['status' => 409, 'code' => 'preview_changed'], $results['loser']);
        $this->assertSame('stale', $batches[$loser]->fresh()->state);
        $this->assertNull($batches[$loser]->fresh()->summary);
        $this->assertSame($winner === 0 ? ['Ana', 'Bia'] : ['Bia', 'Caio'], $this->names(Customer::class));

        $refreshed = app(RefreshImportAction::class)->execute($batches[$loser]->id, $this->actor->id);
        $this->assertSame(2, $refreshed->revision);
        $retry = $this->race([], ['retry' => $this->confirm($refreshed)])['retry'];
        $this->assertSame([1, 1], [$retry['body']['created'], $retry['body']['duplicates']]);
        $this->assertSame(['Ana', 'Bia', 'Caio'], $this->names(Customer::class));
    }

    #[DataProvider('bothOrders')]
    public function test_concurrent_service_imports_respect_the_cap_for_the_whole_batch(int $winner, int $loser): void
    {
        $this->capServices(3);
        $batches = [$this->prepareServices('Corte', 'Cor'), $this->prepareServices('Escova', 'Unha')];

        $results = $this->race(['winner' => $this->confirm($batches[$winner])], ['loser' => $this->confirm($batches[$loser])]);

        $this->assertSame(2, $results['winner']['body']['created']);
        // One slot is left, but a batch is never partially admitted.
        $this->assertSame(['status' => 409, 'code' => 'preview_changed'], $results['loser']);
        $this->assertSame('stale', $batches[$loser]->fresh()->state);
        $this->assertSame($winner === 0 ? ['Cor', 'Corte'] : ['Escova', 'Unha'], $this->names(Service::class));
    }

    #[DataProvider('bothOrders')]
    public function test_disjoint_imports_both_commit_when_they_exactly_fill_the_cap(int $winner, int $loser): void
    {
        $this->capServices(4);
        $batches = [$this->prepareServices('Corte', 'Cor'), $this->prepareServices('Escova', 'Unha')];

        $results = $this->race(['winner' => $this->confirm($batches[$winner])], ['loser' => $this->confirm($batches[$loser])]);

        $this->assertSame([2, 2], [$results['winner']['body']['created'], $results['loser']['body']['created']]);
        $this->assertSame(['Cor', 'Corte', 'Escova', 'Unha'], $this->names(Service::class));
    }

    #[DataProvider('bothOrders')]
    public function test_two_admins_replay_one_result_and_reupload_creates_nothing(int $winner, int $loser): void
    {
        $existing = Customer::factory()->create(['name' => 'Original', 'phone' => '(11) 97777-6666', 'email' => 'original@example.test']);
        $before = $existing->fresh()->getRawOriginal();
        $batch = $this->prepareCustomers(self::ANA, self::BIA, self::CAIO);
        $actors = [$this->actor, User::factory()->create()];

        $results = $this->race(['winner' => $this->confirm($batch, $actors[$winner])], ['loser' => $this->confirm($batch, $actors[$loser])]);

        $summary = $results['winner']['body'];
        $this->assertSame([3, 2, 1], [$summary['considered'], $summary['created'], $summary['duplicates']]);
        $this->assertSame($results['winner'], $results['loser']);
        $this->assertSame($summary, $batch->fresh()->summary);
        $this->assertSame($actors[$winner]->id, $batch->fresh()->confirmed_by);
        $this->assertSame($results['winner'], $this->race([], ['later' => $this->confirm($batch, $actors[$loser])])['later']);

        $again = $this->prepareCustomers(self::ANA, self::BIA, self::CAIO);
        $this->assertSame([0, 3], [$again->counts['create'], $again->counts['duplicate']]);
        $this->assertSame(['status' => 422, 'code' => 'nothing_to_create'], $this->race([], ['again' => $this->confirm($again)])['again']);
        $this->assertSame(['Ana', 'Bia', 'Original'], $this->names(Customer::class));
        $this->assertSame($before, $existing->fresh()->getRawOriginal());
    }

    public function test_replay_that_read_a_ready_preview_returns_the_result_committed_meanwhile(): void
    {
        $batch = $this->prepareCustomers(self::ANA, self::BIA);
        $late = $this->start('late', ['pause_after_read' => true] + $this->confirm($batch));
        $this->waitFor('late', 'read');

        $winner = $this->start('winner', $this->confirm($batch));
        $this->assertSame(0, $winner->wait(), $winner->getErrorOutput());
        $this->assertTrue($late->isRunning());
        file_put_contents($this->directory.'/release', '1');
        $this->assertSame(0, $late->wait(), $late->getErrorOutput());

        $result = json_decode($winner->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([2, 0], [$result['body']['created'], $result['body']['duplicates']]);
        $this->assertSame($result, json_decode($late->getOutput(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(['Ana', 'Bia'], $this->names(Customer::class));
    }

    public static function manualWrites(): array
    {
        return [
            'customer create' => ['customers', 'create', ['status' => 201], 2, ['Ana', 'Bia', 'Manual']],
            'customer update' => ['customers', 'update', ['status' => 200], 2, ['Ana', 'Bia', 'Manual']],
            'customer delete' => ['customers', 'delete', ['status' => 204], 1, ['Bia']],
            'service create over cap' => ['services', 'create', ['code' => 'plan_limit_exceeded'], 2, ['Cor', 'Corte']],
            'service update' => ['services', 'update', ['status' => 200], 2, ['Cor', 'Corte', 'Manual']],
            'service delete' => ['services', 'delete', ['status' => 204], 1, ['Cor']],
        ];
    }

    /** The manual-first order is proven by ManualCatalogIntegrationTest. */
    #[DataProvider('manualWrites')]
    public function test_manual_write_waits_for_a_winning_import(string $entity, string $operation, array $expected, int $created, array $names): void
    {
        $customers = $entity === 'customers';
        $model = $customers ? Customer::class : Service::class;
        $this->capServices($operation === 'create' ? 2 : 3);
        $id = null;
        if ($operation !== 'create') {
            // Deletion targets the record that the preview classified as a duplicate.
            $duplicate = $operation === 'delete';
            $id = $model::factory()->create($customers ? ['name' => 'Old', 'phone' => $duplicate ? '11999998888' : '11966665555'] : ['name' => $duplicate ? 'Corte' : 'Old'])->id;
        }
        $batch = $customers ? $this->prepareCustomers(self::ANA, self::BIA) : $this->prepareServices('Corte', 'Cor');
        $values = $customers ? ['name' => 'Manual', 'phone' => '11999998888'] : ['name' => 'Manual', 'duration_minutes' => 30, 'price' => 40, 'professional_percentage' => 40, 'salon_percentage' => 60];

        $results = $this->race(['import' => $this->confirm($batch)], ['manual' => ['type' => 'manual', 'actor' => $this->actor->id, 'entity' => $entity, 'operation' => $operation, 'id' => $id, 'values' => $values]]);

        $this->assertSame([$created, 2 - $created], [$results['import']['body']['created'], $results['import']['body']['duplicates']]);
        $this->assertSame($expected, $results['manual']);
        $this->assertSame('confirmed', $batch->fresh()->state);
        $this->assertSame($names, $this->names($model));
    }

    public function test_failed_second_insert_leaves_nothing_for_the_waiting_import(): void
    {
        $failing = $this->prepareCustomers(self::ANA, self::BIA);
        $waiting = $this->prepareCustomers(self::ANA, self::CAIO);

        $results = $this->race(['failing' => ['fail_second' => true] + $this->confirm($failing)], ['waiting' => $this->confirm($waiting)]);

        $this->assertSame(['status' => 503, 'code' => 'import_unavailable'], $results['failing']);
        // A leaked partial "Ana" would turn this preview stale.
        $this->assertSame([2, 0], [$results['waiting']['body']['created'], $results['waiting']['body']['duplicates']]);
        $this->assertSame(['failed', 'confirm_failed', null], [$failing->fresh()->state, $failing->fresh()->failure_code, $failing->fresh()->summary]);
        $this->assertSame(['Ana', 'Caio'], $this->names(Customer::class));
    }

    public function test_import_replay_manual_and_public_writers_converge_together(): void
    {
        $professional = Professional::factory()->create(['active' => true]);
        $service = Service::factory()->create(['active' => true, 'duration_minutes' => 60]);
        BusinessHour::factory()->create(['day_of_week' => 2, 'opens_at' => '09:00', 'closes_at' => '11:00']);
        $batch = $this->prepareCustomers(self::ANA, self::BIA);

        $results = $this->race(['import' => $this->confirm($batch)], [
            'replay' => $this->confirm($batch),
            'manual' => ['type' => 'manual', 'actor' => $this->actor->id, 'entity' => 'customers', 'operation' => 'create', 'values' => ['name' => 'Manual', 'phone' => '11955554444']],
            'public' => ['type' => 'public', 'actor' => $this->actor->id, 'values' => ['service_id' => $service->id, 'professional_id' => $professional->id, 'date' => now()->next(Carbon::TUESDAY)->toDateString(), 'starts_at' => '09:00', 'name' => 'Public Name', 'phone' => '+55 (11) 99999-8888', 'email' => 'public@example.test', 'consent' => true]],
        ]);

        $this->assertSame([2, 0], [$results['import']['body']['created'], $results['import']['body']['duplicates']]);
        $this->assertSame($results['import'], $results['replay']);
        $this->assertSame([201, 201], [$results['manual']['status'], $results['public']['status']]);
        $this->assertSame(['Ana', 'Bia', 'Manual'], $this->names(Customer::class));
        $this->assertSame('Ana', Appointment::sole()->customer->name);
    }

    /**
     * @param  array<string, array>  $holder  at most one job, paused inside its first catalog write
     * @param  array<string, array>  $contenders
     * @return array<string, array>
     */
    private function race(array $holder, array $contenders): array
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

    private function start(string $name, array $job): Process
    {
        $process = new Process([PHP_BINARY, __DIR__.'/catalog-concurrency-worker.php', $this->directory, $name, json_encode($job)], base_path(), ['APP_ENV' => 'testing']);
        $process->setTimeout(25);
        $process->start();

        return $this->processes[$name] = $process;
    }

    private function waitFor(string $name, string $signal): void
    {
        $deadline = microtime(true) + 15;
        while (! file_exists($this->directory.'/'.$name.'.'.$signal)) {
            if (microtime(true) > $deadline || ! $this->processes[$name]->isRunning()) {
                $this->fail('barrier not reached: '.$name.'.'.$signal.' '.$this->processes[$name]->getErrorOutput().$this->processes[$name]->getOutput());
            }
            usleep(10000);
        }
    }

    private function confirm(ImportBatch $batch, ?User $actor = null): array
    {
        return ['type' => 'confirm', 'batch' => $batch->id, 'revision' => $batch->revision, 'actor' => ($actor ?? $this->actor)->id];
    }

    private function prepareCustomers(string ...$rows): ImportBatch
    {
        return $this->prepare('customers', "name,phone,email,birth_date,notes\n".implode("\n", $rows)."\n");
    }

    private function prepareServices(string ...$names): ImportBatch
    {
        return $this->prepare('services', "name,duration,price,professional_percentage,salon_percentage\n".implode('', array_map(fn ($name) => $name.",30,40,40,60\n", $names)));
    }

    private function prepare(string $entity, string $content): ImportBatch
    {
        return app(PrepareImportAction::class)->execute($this->actor->id, $entity, UploadedFile::fake()->createWithContent('input.csv', $content));
    }

    private function capServices(int $cap): void
    {
        Plan::create(['name' => 'Catalog', 'slug' => 'catalog', 'price_cents' => 0, 'features' => ['max_services' => $cap]]);
        $this->salon->update(['plan' => 'catalog']);
    }

    private function names(string $model): array
    {
        return $model::orderBy('name')->pluck('name')->all();
    }
}
