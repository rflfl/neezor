<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\CheckImportCleanupAction;
use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\PrepareImportAction;
use App\Domain\Imports\PurgeImportsAction;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PurgeImportsTest extends TestCase
{
    use RefreshDatabase;

    private string $privateRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        Storage::fake('local');
        $this->privateRoot = sys_get_temp_dir().'/neezor-purge-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($this->privateRoot);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->privateRoot);
        parent::tearDown();
    }

    private function prepare(): ImportBatch
    {
        return app(PrepareImportAction::class)->execute(User::factory()->create()->id, 'customers', UploadedFile::fake()->createWithContent('SECRET.csv', "name,phone,email,birth_date,notes\nSECRET,11999998888,private@example.test,,SECRET\n"));
    }

    public static function states(): array
    {
        return [['ready'], ['stale'], ['failed'], ['expired'], ['confirmed']];
    }

    #[DataProvider('states')]
    public function test_47h_boundary_removes_content_only_after_verification_and_preserves_terminal_summary(string $state): void
    {
        $batch = $this->prepare();
        $summary = $state === 'confirmed' ? app(ConfirmImportAction::class)->execute($batch->id, 1, $batch->uploaded_by) : null;
        $batch->update(['state' => $state]);
        $path = $batch->private_path;
        $this->travelTo($batch->uploaded_at->addHours(47)->subSecond());
        $this->assertSame(0, app(PurgeImportsAction::class)->execute()['purged']);
        $this->assertNull($batch->fresh()->purged_at);
        Storage::disk('local')->assertExists($path);
        $this->assertSame(1, $batch->rows()->count());

        $this->travel(1)->seconds();
        $result = app(PurgeImportsAction::class)->execute();
        $fresh = $batch->fresh();
        $this->assertSame(1, $result['purged']);
        $this->assertSame(0, $result['backlog']);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, $fresh->rows()->count());
        $this->assertSame(now()->timestamp, $fresh->purged_at->timestamp);
        $this->assertNull($fresh->private_path);
        $this->assertNull($fresh->sheet_name);
        $this->assertSame('', $fresh->file_hash);
        $this->assertSame('', $fresh->revision_hash);
        $this->assertSame($summary, $fresh->summary);
        $this->assertSame($state === 'confirmed' ? 'confirmed' : 'expired', $fresh->state);
        $this->assertSame($batch->uploaded_at->timestamp, $fresh->uploaded_at->timestamp);
        $this->assertSame($batch->purge_at->timestamp, $fresh->purge_at->timestamp);
        $this->assertSame(0, app(PurgeImportsAction::class)->execute()['purged']);
        if ($summary !== null) {
            $this->travel(3)->hours();
            $this->assertSame($summary, app(ConfirmImportAction::class)->execute($batch->id, 999, $batch->uploaded_by));
        }
    }

    public static function deleteResults(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('deleteResults')]
    public function test_storage_failure_or_lying_success_never_marks_purged_and_retries_without_pii(bool $deleteResult): void
    {
        $batch = $this->prepare();
        $this->travel(47)->hours();
        $disk = Storage::disk('local');
        $fake = Mockery::mock($disk);
        $fake->shouldReceive('delete')->with($batch->private_path)->once()->andReturn($deleteResult);
        Storage::set('local', $fake);
        Log::spy();
        try {
            $this->artisan('imports:purge')->assertFailed();
            $this->assertNull($batch->fresh()->purged_at);
            $this->assertSame(1, $batch->rows()->count());
            $this->assertTrue($disk->exists($batch->private_path));
            $this->assertSame(1, DB::table('import_cleanup_status')->value('failures'));
            Log::shouldHaveReceived('error')->with('import.cleanup_failed', ['import_id' => $batch->id, 'kind' => 'batch', 'code' => 'cleanup_failed']);
            Log::shouldHaveReceived('info')->with('import.cleanup_heartbeat', Mockery::on(fn ($context) => $context['backlog'] === 1 && $context['failures'] === 1 && ! str_contains(json_encode($context), 'SECRET') && ! str_contains(json_encode($context), $batch->private_path)));
        } finally {
            Storage::set('local', $disk);
        }
        $this->assertSame(1, app(PurgeImportsAction::class)->execute()['purged']);
        $this->assertNotNull($batch->fresh()->purged_at);
    }

    public function test_database_failure_after_file_deletion_leaves_rows_and_retry_eligible(): void
    {
        $batch = $this->prepare();
        $this->travel(47)->hours();
        $fail = true;
        DB::connection()->beforeExecuting(function ($query) use (&$fail): void {
            if ($fail && str_starts_with($query, 'delete from "import_rows"')) {
                $fail = false;
                throw new RuntimeException('SECRET private@example.test SQL /path token');
            }
        });
        $result = app(PurgeImportsAction::class)->execute();
        $this->assertSame(1, $result['failures']);
        Storage::disk('local')->assertMissing($batch->private_path);
        $this->assertSame(1, $batch->rows()->count());
        $this->assertNull($batch->fresh()->purged_at);
        $this->assertSame(1, $result['backlog']);
        $this->assertSame(1, app(PurgeImportsAction::class)->execute()['purged']);
        $this->assertSame(0, $batch->rows()->count());
        $this->assertNotNull($batch->fresh()->purged_at);
    }

    public function test_orphan_upload_and_reader_workspace_use_original_receipt_even_when_mtime_changes(): void
    {
        $batch = $this->prepare();
        $this->assertStringStartsWith('imports/'.$this->organization->id.'/'.$batch->uploaded_at->timestamp.'-', $batch->private_path);
        $orphan = 'imports/999/'.$batch->uploaded_at->timestamp.'-orphan.csv';
        $recent = 'imports/999/'.now()->addHour()->timestamp.'-recent.csv';
        $disk = Storage::disk('local');
        $disk->put($orphan, 'SECRET');
        $disk->put($recent, 'new');
        $reader = storage_path('app/private/imports/reader/'.$batch->uploaded_at->timestamp.'-workspace');
        File::ensureDirectoryExists($reader);
        File::put($reader.'/SECRET.xml', 'private@example.test');
        $this->travel(47)->hours();
        touch($disk->path($orphan), now()->timestamp);
        touch($reader, now()->timestamp);
        $this->assertSame(3, app(PurgeImportsAction::class)->execute()['purged']);
        $disk->assertMissing($orphan);
        $disk->assertExists($recent);
        $this->assertFalse(File::exists($reader));
        $this->assertSame(0, app(PurgeImportsAction::class)->execute()['purged']);
    }

    public function test_cross_tenant_cleanup_includes_soft_deleted_organization_without_changing_current_tenant(): void
    {
        $first = $this->prepare();
        $other = Organization::factory()->create();
        TenantManager::setCurrentTenant($other);
        $second = $this->prepare();
        $other->delete();
        TenantManager::setCurrentTenant($this->organization);
        $this->travel(47)->hours();
        $this->assertSame(2, app(PurgeImportsAction::class)->execute()['purged']);
        $this->assertSame(0, $first->rows()->count());
        $this->assertSame(0, $second->rows()->count());
        $this->assertNotNull(ImportBatch::withoutGlobalScope('organization')->findOrFail($second->id)->purged_at);
        $this->assertSame($this->organization->id, TenantManager::getTenantId());
    }

    public function test_external_health_check_detects_missing_heartbeat_without_rewriting_it(): void
    {
        $this->artisan('imports:check-cleanup')->assertFailed();
        $this->assertDatabaseCount('import_cleanup_status', 0);
        $this->artisan('imports:purge')->assertSuccessful();
        $this->artisan('imports:check-cleanup')->assertSuccessful();
        $heartbeat = DB::table('import_cleanup_status')->first();
        $this->travel(2)->minutes();
        Log::spy();
        $this->artisan('imports:check-cleanup')->assertFailed();
        $this->assertEquals($heartbeat, DB::table('import_cleanup_status')->first());
        Log::shouldHaveReceived('log')->with('error', 'import.cleanup_health', Mockery::on(fn ($context) => $context['heartbeat_missing'] && ! $context['healthy'] && $context['backlog'] === 0));
    }

    public function test_failed_cleanup_escalates_at_47h30_and_deadline_violation_survives_late_success(): void
    {
        $batch = $this->prepare();
        $this->travel(47)->hours();
        $disk = Storage::disk('local');
        $fake = Mockery::mock($disk);
        $fake->shouldReceive('delete')->andReturn(false);
        Storage::set('local', $fake);
        try {
            $failed = app(PurgeImportsAction::class)->execute();
            $this->assertSame(1, $failed['failures']);
            $this->assertFalse($failed['escalated']);
            $this->travel(29)->minutes();
            $this->assertFalse(app(CheckImportCleanupAction::class)->execute()['escalated']);
            $this->travel(1)->minutes();
            $health = app(CheckImportCleanupAction::class)->execute();
            $this->assertTrue($health['escalated']);
            $this->assertSame(47 * 3600 + 1800, $health['oldest_age_seconds']);
            $this->assertFalse($health['deadline_missed']);
            $this->travel(30)->minutes();
            $this->assertTrue(app(CheckImportCleanupAction::class)->execute()['deadline_missed']);
        } finally {
            Storage::set('local', $disk);
        }
        Log::spy();
        $result = app(PurgeImportsAction::class)->execute();
        $this->assertSame(0, $result['backlog']);
        $this->assertTrue($result['deadline_missed']);
        $this->assertSame(now()->toDateTimeString(), DB::table('import_cleanup_status')->value('last_deadline_missed_at'));
        Log::shouldHaveReceived('critical')->with('import.cleanup_overdue', Mockery::on(fn ($context) => $context['deadline_missed'] === true));
        $this->assertNotNull($batch->fresh()->purged_at);
    }

    public function test_inventory_failure_cannot_refresh_completed_heartbeat_or_leak_exception(): void
    {
        $this->artisan('imports:purge')->assertSuccessful();
        $completed = DB::table('import_cleanup_status')->value('completed_at');
        $this->travel(2)->minutes();
        $disk = Storage::disk('local');
        $fake = Mockery::mock($disk);
        $fake->shouldReceive('allFiles')->andThrow(new RuntimeException('SECRET private@example.test /private/path TOKEN'));
        Storage::set('local', $fake);
        Log::spy();
        try {
            $this->artisan('imports:purge')->expectsOutput('import_cleanup_unavailable')->assertFailed();
            $this->assertSame($completed, DB::table('import_cleanup_status')->value('completed_at'));
            $this->assertSame(1, DB::table('import_cleanup_status')->value('failures'));
            $this->artisan('imports:check-cleanup')->expectsOutput('import_cleanup_unavailable')->assertFailed();
            Log::shouldHaveReceived('error')->with('import.cleanup_failed', ['code' => 'inventory_unavailable']);
            Log::shouldHaveReceived('critical')->with('import.cleanup_health', ['code' => 'health_unavailable']);
        } finally {
            Storage::set('local', $disk);
        }
    }

    public function test_partial_orphan_workspace_failure_retries_using_original_receipt(): void
    {
        $received = now()->timestamp;
        $reader = storage_path('app/private/imports/reader/'.$received.'-partial');
        File::ensureDirectoryExists($reader);
        File::put($reader.'/first.xml', 'SECRET');
        File::put($reader.'/remaining.xml', 'private@example.test');
        $this->travel(47)->hours();
        $filesystem = File::getFacadeRoot();
        File::partialMock()->shouldReceive('deleteDirectory')->with($reader)->once()->andReturnUsing(function () use ($reader) {
            unlink($reader.'/first.xml');
            touch($reader, now()->timestamp);

            return false;
        });
        Log::spy();
        try {
            $result = app(PurgeImportsAction::class)->execute();
            $this->assertSame(1, $result['failures']);
            $this->assertSame(1, $result['backlog']);
            $this->assertTrue(is_file($reader.'/remaining.xml'));
            Log::shouldHaveReceived('error')->with('import.cleanup_failed', ['import_id' => null, 'kind' => 'reader', 'code' => 'cleanup_failed']);
        } finally {
            File::swap($filesystem);
        }
        $this->travel(1)->minutes();
        $this->assertSame(1, app(PurgeImportsAction::class)->execute()['purged']);
        $this->assertFalse(File::exists($reader));
    }

    public function test_deadline_crossed_during_deletion_remains_observable_after_backlog_is_cleared(): void
    {
        $batch = $this->prepare();
        $this->travelTo($batch->uploaded_at->addHours(48)->subMinute());
        $disk = Storage::disk('local');
        $fake = Mockery::mock($disk);
        $fake->shouldReceive('delete')->with($batch->private_path)->once()->andReturnUsing(function ($path) use ($disk) {
            $this->travel(2)->minutes();

            return $disk->delete($path);
        });
        Storage::set('local', $fake);
        try {
            $result = app(PurgeImportsAction::class)->execute();
            $this->assertSame(0, $result['backlog']);
            $this->assertTrue($result['deadline_missed']);
            $this->assertSame(now()->toDateTimeString(), DB::table('import_cleanup_status')->value('last_deadline_missed_at'));
        } finally {
            Storage::set('local', $disk);
        }
        app(PurgeImportsAction::class)->execute();
        $health = app(CheckImportCleanupAction::class)->execute();
        $this->assertTrue($health['healthy']);
        $this->assertSame(now()->toDateTimeString(), $health['last_deadline_missed_at']);
    }

    public function test_purge_is_scheduled_every_minute_with_overlap_protection(): void
    {
        $events = collect(Schedule::events())->filter(fn ($event) => str_contains($event->command ?? '', 'imports:purge'));
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(5, $event->expiresAt);
    }
}
