<?php

namespace Tests\Integration\Activation;

use App\Domain\Imports\PrepareImportAction;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConfirmImportIntegrationTest extends TestCase
{
    public static function races(): array
    {
        return [['hold', 'confirm'], ['fail', 'rollback']];
    }

    #[DataProvider('races')]
    public function test_same_preview_commits_once_and_late_failure_preserves_winner(string $mode, string $barrier): void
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
            $file = UploadedFile::fake()->createWithContent('input.csv', "name,phone,email,birth_date,notes\nAna,11999998888,,,\nBia,11988887777,,,\n");
            $batch = app(PrepareImportAction::class)->execute($actor->id, 'customers', $file);
            foreach ([$mode, 'normal'] as $name) {
                $processes[$name] = new Process([PHP_BINARY, __DIR__.'/confirm-worker.php', $directory.'/connection.json', $directory, $batch->id, (string) $actor->id, $name], base_path(), ['APP_ENV' => 'testing']);
                $processes[$name]->setTimeout(25);
            }
            $processes[$mode]->start();
            $this->waitFor($directory.'/'.$barrier.'.entered');
            $processes['normal']->start();
            $this->waitFor($directory.'/normal.attempt');
            if ($mode === 'hold') {
                usleep(100000);
                $this->assertTrue($processes['normal']->isRunning());
                $this->assertSame('', $processes['normal']->getOutput());
                file_put_contents($directory.'/'.$barrier.'.release', '1');
            }
            $this->assertSame(0, $processes['normal']->wait(), $processes['normal']->getErrorOutput());
            if ($mode === 'fail') {
                file_put_contents($directory.'/'.$barrier.'.release', '1');
            }
            $this->assertSame(0, $processes[$mode]->wait(), $processes[$mode]->getErrorOutput());
            $winner = json_decode($processes['normal']->getOutput(), true);
            $this->assertIsArray($winner, $processes['normal']->getOutput());
            $this->assertSame($winner, json_decode($processes[$mode]->getOutput(), true), $processes[$mode]->getOutput());
            $this->assertSame(2, $winner['created']);
            $this->assertSame(0, $winner['duplicates']);
            $this->assertSame(2, Customer::count());
            $stored = ImportBatch::findOrFail($batch->id);
            $this->assertSame('confirmed', $stored->state);
            $this->assertNull($stored->failure_code);
            $this->assertSame($winner, $stored->summary);
            $this->assertSame($actor->id, $stored->confirmed_by);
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
