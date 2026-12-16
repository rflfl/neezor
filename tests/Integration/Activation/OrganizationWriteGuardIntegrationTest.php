<?php

namespace Tests\Integration\Activation;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\Organization;
use App\Services\TenantManager;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OrganizationWriteGuardIntegrationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/activation-guard-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        touch($this->directory.'/db.sqlite');
        $configuration = getenv('ACTIVATION_GUARD_MYSQL_CONFIG')
            ? json_decode(file_get_contents(getenv('ACTIVATION_GUARD_MYSQL_CONFIG')), true)
            : ['driver' => 'sqlite', 'database' => $this->directory.'/db.sqlite', 'prefix' => '', 'busy_timeout' => 5000];
        config(['database.connections.activation_guard' => $configuration]);
        file_put_contents($this->directory.'/connection.json', json_encode($configuration));
        chmod($this->directory.'/connection.json', 0600);
        DB::connection('activation_guard')->statement('CREATE TABLE organizations (id INTEGER PRIMARY KEY, value INTEGER NOT NULL, deleted_at DATETIME NULL)');
        DB::connection('activation_guard')->table('organizations')->insert(['id' => 1, 'value' => 0]);
        $tenant = new Organization;
        $tenant->id = 1;
        $tenant->setConnection('activation_guard');
        TenantManager::setCurrentTenant($tenant);
    }

    protected function tearDown(): void
    {
        DB::connection('activation_guard')->statement('DROP TABLE IF EXISTS organizations');
        DB::purge('activation_guard');
        foreach (glob($this->directory.'/*') as $path) {
            unlink($path);
        }
        rmdir($this->directory);
        TenantManager::clearCurrentTenant();
        parent::tearDown();
    }

    public function test_snapshot_reads_subscription_then_shared_plans_on_guard_connection(): void
    {
        $connection = DB::connection('activation_guard');
        $connection->statement('CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, organization_id INTEGER, plan_id INTEGER)');
        $connection->statement('CREATE TABLE plans (id INTEGER PRIMARY KEY, slug VARCHAR(255), features TEXT)');
        try {
            $connection->table('plans')->insert(['id' => 1, 'slug' => 'basic', 'features' => '{"max_services":7}']);
            $connection->table('subscriptions')->insert(['id' => 1, 'organization_id' => 1, 'plan_id' => 1]);
            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                if ($query->connectionName === 'activation_guard') {
                    $queries[] = strtolower($query->sql);
                }
            });
            (new OrganizationWriteGuard)->run(1, function () {
                $snapshot = CurrentEntitlementSnapshot::capture(1);
                $this->assertSame(7, $snapshot->cap('services'));
            });
            $subscriptionIndex = array_key_first(array_filter($queries, fn ($sql) => str_contains($sql, 'subscriptions')));
            $planIndex = array_key_first(array_filter($queries, fn ($sql) => str_contains($sql, 'plans')));
            $this->assertLessThan($planIndex, $subscriptionIndex);
            $this->assertStringContainsString('order by', $queries[$planIndex]);
            if ($connection->getDriverName() === 'mysql') {
                $this->assertStringContainsString('for update', $queries[$subscriptionIndex]);
                $this->assertStringContainsString('lock in share mode', $queries[$planIndex]);
            }
        } finally {
            $connection->statement('DROP TABLE subscriptions');
            $connection->statement('DROP TABLE plans');
        }
    }

    public function test_first_operation_is_update_and_callback_uses_same_transaction(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if ($query->connectionName === 'activation_guard') {
                $queries[] = $query->sql;
            }
        });
        $result = (new OrganizationWriteGuard)->run(1, function ($organization, $connection) {
            $this->assertSame(1, $connection->transactionLevel());
            $this->assertSame(1, $organization->id);
            $connection->table('organizations')->where('id', 1)->update(['value' => 7]);

            return 'committed';
        });
        $expected = DB::connection('activation_guard')->getDriverName() === 'mysql'
            ? 'update `organizations` set `id` = id where `id` = ?'
            : 'update "organizations" set "id" = id where "id" = ?';
        $this->assertSame($expected, $queries[0]);
        $this->assertSame('committed', $result);
        $this->assertSame(7, DB::connection('activation_guard')->table('organizations')->value('value'));
    }

    public function test_callback_failure_rolls_back_all_writes(): void
    {
        try {
            (new OrganizationWriteGuard)->run(1, function ($organization, $connection) {
                $connection->table('organizations')->where('id', 1)->update(['value' => 7]);
                throw new RuntimeException('rollback');
            });
            $this->fail('Expected failure');
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }
        $this->assertSame(0, DB::connection('activation_guard')->table('organizations')->value('value'));
    }

    public function test_wrong_tenant_aborts_without_writes(): void
    {
        try {
            (new OrganizationWriteGuard)->run(2, fn () => $this->fail('Must not run'));
            $this->fail('Expected tenant rejection');
        } catch (LogicException $exception) {
            $this->assertSame('organization_write_tenant_required', $exception->getMessage());
        }
        $this->assertSame(0, DB::connection('activation_guard')->table('organizations')->value('value'));
    }

    public function test_concurrency_retry_is_limited_and_each_failed_attempt_rolls_back(): void
    {
        $attempts = 0;
        try {
            (new OrganizationWriteGuard)->run(1, function ($organization, $connection) use (&$attempts) {
                $attempts++;
                $connection->table('organizations')->where('id', 1)->update(['value' => $attempts]);
                throw new PDOException('database is locked');
            });
            $this->fail('Expected failure');
        } catch (PDOException $exception) {
            $this->assertSame('database is locked', $exception->getMessage());
        }
        $this->assertSame(3, $attempts);
        $this->assertSame(0, DB::connection('activation_guard')->table('organizations')->value('value'));
    }

    public function test_retry_can_commit_after_contention_without_partial_prior_attempt(): void
    {
        $attempts = 0;
        $result = (new OrganizationWriteGuard)->run(1, function ($organization, $connection) use (&$attempts) {
            $seen = (int) $connection->table('organizations')->value('value');
            $connection->table('organizations')->where('id', 1)->update(['value' => $seen + 1]);
            if (++$attempts < 3) {
                throw new PDOException('database is locked');
            }

            return $seen;
        });
        $this->assertSame(0, $result);
        $this->assertSame(3, $attempts);
        $this->assertSame(1, DB::connection('activation_guard')->table('organizations')->value('value'));
    }

    public function test_quota_last_slot_is_admitted_once_across_processes(): void
    {
        $connection = DB::connection('activation_guard');
        $connection->statement('CREATE TABLE import_attempts (organization_id INTEGER, user_id INTEGER, operation VARCHAR(16), attempted_at BIGINT)');
        $processes = [];
        try {
            for ($i = 0; $i < 9; $i++) {
                $connection->table('import_attempts')->insert(['organization_id' => 1, 'user_id' => 1, 'operation' => 'upload', 'attempted_at' => time()]);
            }
            foreach (['quotaA', 'quotaB'] as $name) {
                $process = new Process([PHP_BINARY, __DIR__.'/guard-worker.php', $this->directory.'/connection.json', $this->directory, $name], base_path(), ['APP_ENV' => 'testing']);
                $process->setTimeout(15);
                $process->start();
                $processes[] = $process;
            }
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
                $results[] = $process->getOutput();
            }
            sort($results);
            $this->assertSame(['admitted', 'rejected'], $results);
            $this->assertSame(10, $connection->table('import_attempts')->count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            $connection->statement('DROP TABLE import_attempts');
        }
    }

    public function test_trusted_guard_restores_context_after_exhausted_retry(): void
    {
        $previous = TenantManager::getCurrentTenant();
        $org = clone $previous;
        TenantManager::clearCurrentTenant();
        $attempts = 0;
        try {
            app(OrganizationWriteGuard::class)->runForOrganization($org, function () use (&$attempts): void {
                $attempts++;
                throw new PDOException('database is locked');
            });
            $this->fail('retry should fail');
        } catch (PDOException) {
            $this->assertSame(3, $attempts);
        }
        $this->assertNull(TenantManager::getCurrentTenant());
    }

    public static function billingWriters(): array
    {
        return [['manual'], ['asaas'], ['scheduler'], ['schedulerMissing'], ['planEditor']];
    }

    #[DataProvider('billingWriters')]
    public function test_billing_writer_waits_for_organization_guard_and_updates_fallback_atomically(string $provider): void
    {
        $connection = DB::connection('activation_guard');
        $connection->statement('ALTER TABLE organizations ADD COLUMN plan VARCHAR(255)');
        $connection->statement('ALTER TABLE organizations ADD COLUMN status VARCHAR(32)');
        $connection->statement('ALTER TABLE organizations ADD COLUMN updated_at DATETIME NULL');
        $connection->table('organizations')->update(['plan' => 'basic', 'status' => 'trial']);
        $connection->statement('CREATE TABLE plans (id INTEGER PRIMARY KEY, slug VARCHAR(255), features TEXT, is_active INTEGER, archived_at DATETIME NULL, name VARCHAR(255) NULL, price_cents INTEGER NULL, trial_days INTEGER NULL, updated_at DATETIME NULL)');
        $connection->statement('CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, organization_id INTEGER, plan_id INTEGER, price_cents INTEGER NULL, scheduled_price_cents INTEGER NULL, status VARCHAR(32), scheduled_plan_id INTEGER NULL, scheduled_plan_starts_at DATETIME NULL, current_period_start DATETIME NULL, current_period_end DATETIME NULL, updated_at DATETIME NULL)');
        $connection->table('plans')->insert([
            ['id' => 1, 'slug' => 'basic', 'features' => '{}', 'is_active' => 1],
            ['id' => 2, 'slug' => 'pro', 'features' => '{}', 'is_active' => 1],
        ]);
        $connection->table('subscriptions')->insert(['id' => 1, 'organization_id' => 1, 'plan_id' => 1, 'status' => 'trialing']);
        $connection->getSchemaBuilder()->create('audit_logs', function ($table): void {
            $table->id();
            $table->integer('actor_id')->nullable();
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->integer('target_id')->nullable();
            $table->text('metadata')->nullable();
            $table->string('ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        if (str_starts_with($provider, 'scheduler')) {
            $connection->table('subscriptions')->update(['scheduled_plan_id' => $provider === 'schedulerMissing' ? 999 : 2, 'scheduled_plan_starts_at' => now()->subMinute()]);
        }
        $holder = new Process([PHP_BINARY, __DIR__.'/guard-worker.php', $this->directory.'/connection.json', $this->directory, $provider === 'planEditor' ? 'planHolder' : 'holder'], base_path(), ['APP_ENV' => 'testing']);
        $writer = new Process([PHP_BINARY, __DIR__.'/guard-worker.php', $this->directory.'/connection.json', $this->directory, $provider], base_path(), ['APP_ENV' => 'testing']);
        try {
            $holder->start();
            $this->barrier('holder.entered');
            $writer->start();
            $this->barrier($provider.'.attempt');
            usleep(100000);
            $this->assertTrue($writer->isRunning());
            $this->assertSame('', $writer->getOutput());
            file_put_contents($this->directory.'/holder.release', '1');
            $this->assertSame(0, $holder->wait(), $holder->getErrorOutput());
            $this->assertSame(0, $writer->wait(), $writer->getErrorOutput());
            $missing = in_array($provider, ['schedulerMissing', 'planEditor'], true);
            $expectedId = $missing ? 1 : 2;
            $expectedSlug = $missing ? 'basic' : 'pro';
            $expected = ['plan_id' => $expectedId, 'fallback' => $expectedSlug];
            if (str_starts_with($provider, 'scheduler')) {
                $expected = ['exit' => 0] + $expected + ['scheduled' => null];
            }
            $this->assertSame($expected, json_decode($writer->getOutput(), true), $writer->getOutput());
            $this->assertSame($expectedId, (int) $connection->table('subscriptions')->value('plan_id'));
            $this->assertSame($expectedSlug, $connection->table('organizations')->value('plan'));
            if ($provider === 'planEditor') {
                $this->assertSame(9, json_decode($connection->table('plans')->where('id', 2)->value('features'), true)['max_services']);
                $queries = json_decode(file_get_contents($this->directory.'/planEditor.queries'), true);
                $sql = strtolower(implode(' ', array_column($queries, 'query')));
                $this->assertStringNotContainsString('organizations', $sql);
                $this->assertStringNotContainsString('subscriptions', $sql);
                if ($connection->getDriverName() === 'mysql') {
                    $this->assertStringContainsString('for update', $queries[0]['query']);
                }

            }
        } finally {
            $holder->stop();
            $writer->stop();
            $connection->statement('DROP TABLE subscriptions');
            $connection->statement('DROP TABLE plans');
            $connection->statement('DROP TABLE audit_logs');
        }
    }

    public static function orders(): array
    {
        return [['A', 'B'], ['B', 'A']];
    }

    #[DataProvider('orders')]
    public function test_distinct_processes_serialize_both_orders(string $first, string $second): void
    {
        $processes = [];
        try {
            foreach ([$first, $second] as $name) {
                $processes[$name] = new Process([PHP_BINARY, __DIR__.'/guard-worker.php', $this->directory.'/connection.json', $this->directory, $name], base_path(), ['APP_ENV' => 'testing']);
                $processes[$name]->setTimeout(15);
            }
            $processes[$first]->start();
            $this->barrier($first.'.entered');
            $processes[$second]->start();
            $this->barrier($second.'.attempt');
            usleep(100000);
            $this->assertFileDoesNotExist($this->directory.'/'.$second.'.entered');
            touch($this->directory.'/'.$first.'.release');
            $this->barrier($second.'.entered');
            touch($this->directory.'/'.$second.'.release');
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            }
            $this->assertSame(['seen' => 0], json_decode($processes[$first]->getOutput(), true));
            $this->assertSame(['seen' => 1], json_decode($processes[$second]->getOutput(), true));
            $this->assertSame(2, DB::connection('activation_guard')->table('organizations')->value('value'));
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
        }
    }

    private function barrier(string $name): void
    {
        $deadline = microtime(true) + 10;
        while (! file_exists($this->directory.'/'.$name)) {
            if (microtime(true) > $deadline) {
                $this->fail('Barrier timed out: '.$name);
            }
            usleep(10000);
        }
    }
}
