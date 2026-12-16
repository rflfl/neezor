<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ImportAttemptQuota;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PrepareImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(string $body = "name,phone,email,birth_date,notes\nAna,11999998888,,,=1+1\n", string $name = 'private-name.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $body);
    }

    public function test_publishes_complete_private_review_and_upload_anchored_deadlines(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->create();
        $response = $this->actingAs($user)->postJson('/api/imports', ['entity_type' => 'customers', 'file' => $this->upload()]);
        $response->assertCreated()->assertJsonPath('state', 'ready')->assertJsonPath('revision', 1)->assertJsonPath('can_confirm', true)->assertJsonPath('counts', ['considered' => 1, 'create' => 1, 'duplicate' => 0, 'error' => 0]);
        $batch = ImportBatch::findOrFail($response->json('id'));
        $this->assertSame($user->id, $batch->uploaded_by);
        $this->assertSame(TenantManager::getTenantId(), $batch->organization_id);
        $this->assertSame(now()->timestamp, $batch->uploaded_at->timestamp);
        $this->assertSame(now()->addHours(24)->timestamp, $batch->expires_at->timestamp);
        $this->assertSame(now()->addHours(48)->timestamp, $batch->purge_at->timestamp);
        Storage::disk('local')->assertExists($batch->private_path);
        $this->assertSame('private', Storage::disk('local')->getVisibility($batch->private_path));
        $this->assertStringNotContainsString('private-name', $batch->private_path);
        $this->assertStringNotContainsString('private_path', $response->getContent());
        $this->assertSame(hash('sha256', Storage::disk('local')->get($batch->private_path)), $batch->file_hash);
        $row = $batch->rows()->sole();
        $this->assertSame(2, $row->line_number);
        $this->assertSame('create', $row->classification);
        $this->assertSame('=1+1', $row->values['notes']);
        $this->assertSame([], $row->reasons);
        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Service::count());
    }

    public function test_errors_are_rows_and_review_is_not_confirmable(): void
    {
        $body = "name,phone,email,birth_date,notes\nAna,11999998888,,,\nAgain,11999998888,,,\nBad,12,,,\n";
        $response = $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'customers', 'file' => $this->upload($body)]);
        $response->assertCreated()->assertJsonPath('can_confirm', false)->assertJsonPath('counts', ['considered' => 3, 'create' => 1, 'duplicate' => 1, 'error' => 1]);
        $rows = ImportBatch::findOrFail($response->json('id'))->rows()->orderBy('line_number')->get();
        $this->assertSame(['create', 'duplicate', 'error'], $rows->pluck('classification')->all());
        $this->assertSame([2, 3, 4], $rows->pluck('line_number')->all());
        $this->assertSame(['phone' => 'duplicate_in_file'], $rows[1]->reasons);
        $this->assertSame(0, Customer::count());
    }

    public static function invalidFiles(): array
    {
        return [['bad.csv', 'bad headers', 'invalid_headers'], ['bad.txt', 'x', 'invalid_format'], ['bad.csv', "name,phone,email,birth_date,notes\n".str_repeat("Ana,11999998888,,,\n", 5001), 'row_count_limit'], ['bad.csv', "name,phone,email,birth_date,notes\n\xFF", 'invalid_utf8']];
    }

    #[DataProvider('invalidFiles')]
    public function test_file_errors_have_code_and_publish_nothing(string $name, string $body, string $code): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'customers', 'file' => $this->upload($body, $name)])->assertStatus(422)->assertJsonPath('code', $code);
        $this->assertSame(0, ImportBatch::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, Customer::count());
    }

    public function test_size_limit_and_envelope_validation(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'customers', 'file' => UploadedFile::fake()->create('large.csv', 5121)])->assertStatus(422)->assertJsonPath('code', 'file_size_limit');
        $this->postJson('/api/imports', ['entity_type' => 'unknown'])->assertStatus(422)->assertJsonValidationErrors(['entity_type', 'file']);
        $this->assertSame(0, ImportBatch::count());
    }

    public function test_access_is_checked_before_read_or_quota(): void
    {
        $this->postJson('/api/imports', [])->assertUnauthorized();
        $user = User::factory()->create();
        $user->organizations()->updateExistingPivot(TenantManager::getTenantId(), ['role' => 'attendant']);
        $this->actingAs($user)->postJson('/api/imports', [])->assertForbidden();
        $user->organizations()->detach();
        $this->postJson('/api/imports', [])->assertForbidden();
        $this->assertSame(0, DB::table('import_attempts')->count());
    }

    public function test_quota_rejects_before_parsing_and_does_not_publish(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 10; $i++) {
            app(ImportAttemptQuota::class)->admit(TenantManager::getTenantId(), $user->id, 'upload');
        }
        $this->actingAs($user)->postJson('/api/imports', ['entity_type' => 'customers', 'file' => $this->upload('invalid')])->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('code', 'import_rate_limit');
        $this->assertSame(0, ImportBatch::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_database_failure_rolls_back_rows_removes_file_and_sanitizes_logs(): void
    {
        Log::shouldReceive('warning')->once()->with('import.prepare_failed', \Mockery::on(fn ($context) => array_keys($context) === ['import_id', 'organization_id', 'actor_id', 'entity_type', 'state', 'counts', 'code'] && $context['code'] === 'prepare_failed'));
        ImportRow::creating(function (): void {
            throw new RuntimeException('SECRET PII SQL path');
        });
        try {
            $response = $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'customers', 'file' => $this->upload()]);
            $response->assertStatus(503)->assertExactJson(['message' => 'import_unavailable', 'code' => 'import_unavailable']);
            $this->assertSame(0, ImportBatch::count());
            $this->assertSame(0, ImportRow::count());
            $this->assertSame([], Storage::disk('local')->allFiles());
            $this->assertSame(1, DB::table('import_attempts')->count());
        } finally {
            ImportRow::flushEventListeners();
        }
    }

    public function test_service_review_persists_financial_values_without_service_or_category(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'services', 'file' => $this->upload("name,duration,price,professional_percentage,salon_percentage\nCorte,30,45.50,40,60\n")]);
        $response->assertCreated()->assertJsonPath('can_confirm', true)->assertJsonPath('counts.create', 1);
        $row = ImportBatch::findOrFail($response->json('id'))->rows()->sole();
        $this->assertSame(['name' => 'Corte', 'duration_minutes' => 30, 'price' => '45.50', 'professional_percentage' => '40', 'salon_percentage' => '60'], $row->values);
        $this->assertSame(0, Service::count());
        $this->assertSame(0, ServiceCategory::count());
    }

    public function test_storage_failure_returns_sanitized_503_without_published_batch(): void
    {
        $disk = \Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        Log::shouldReceive('warning')->once()->with('import.prepare_failed', \Mockery::type('array'));
        $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'customers', 'file' => $this->upload()])->assertStatus(503)->assertExactJson(['message' => 'import_unavailable', 'code' => 'import_unavailable']);
        $this->assertSame(0, ImportBatch::count());
        $this->assertSame(0, ImportRow::count());
        $this->assertSame(0, Customer::count());
    }

    public function test_xlsx_upload_publishes_first_sheet_and_literal_values(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'activation-xlsx');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('Clientes');
            $writer->addRow(Row::fromValues(['name', 'phone', 'email', 'birth_date', 'notes']));
            $writer->addRow(Row::fromValues(['Ana', '11999998888', '', '', '=1+1']));
            $writer->addNewSheetAndMakeItCurrent();
            $writer->addRow(Row::fromValues(['ignored']));
            $writer->close();
            $response = $this->actingAs(User::factory()->create())->postJson('/api/imports', ['entity_type' => 'customers', 'file' => new UploadedFile($path, 'private.xlsx', null, null, true)]);
            $response->assertCreated()->assertJsonPath('sheet_name', 'Clientes')->assertJsonPath('counts.considered', 1);
            $this->assertSame('=1+1', ImportBatch::findOrFail($response->json('id'))->rows()->sole()->values['notes']);
            $this->assertSame(0, Customer::count());
        } finally {
            unlink($path);
        }
    }
}
