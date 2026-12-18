<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ConfirmImportAction;
use App\Domain\Imports\PrepareImportAction;
use App\Domain\Imports\PurgeImportsAction;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReadImportTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        Storage::fake('local');
        $this->actor = User::factory()->create();
    }

    private function prepare(string $rows = "Ana,11999998888,private@example.test,,notes\n"): ImportBatch
    {
        return app(PrepareImportAction::class)->execute($this->actor->id, 'customers', UploadedFile::fake()->createWithContent('SECRET.csv', "name,phone,email,birth_date,notes\n".$rows));
    }

    private function callRoute(string $name, string $id)
    {
        return match ($name) {
            'template' => $this->getJson('/api/imports/templates/customers/csv'),
            'upload' => $this->postJson('/api/imports', ['entity_type' => 'customers', 'file' => UploadedFile::fake()->createWithContent('new.csv', "name,phone,email,birth_date,notes\nBia,11988887777,,,\n")]),
            'metadata' => $this->getJson('/api/imports/'.$id),
            'rows' => $this->getJson('/api/imports/'.$id.'/rows'),
            'confirm' => $this->postJson('/api/imports/'.$id.'/confirm', ['revision' => 1]),
            'refresh' => $this->postJson('/api/imports/'.$id.'/refresh'),
        };
    }

    public static function routes(): array
    {
        return array_map(fn ($route) => [$route], ['template', 'upload', 'metadata', 'rows', 'confirm', 'refresh']);
    }

    #[DataProvider('routes')]
    public function test_every_import_route_requires_authentication_and_current_admin_role(string $route): void
    {
        $batch = $this->prepare();
        $before = $batch->fresh()->getRawOriginal();
        $attempts = DB::table('import_attempts')->count();
        $this->callRoute($route, $batch->id)->assertUnauthorized();
        $this->actor->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);
        $this->actingAs($this->actor);
        // Even an unknown UUID cannot bypass the admin check and disclose existence.
        $this->callRoute($route, '00000000-0000-4000-8000-000000000000')->assertForbidden();
        $this->callRoute($route, $batch->id)->assertForbidden();
        $this->assertSame($before, $batch->fresh()->getRawOriginal());
        $this->assertSame($attempts, DB::table('import_attempts')->count());
        $this->assertSame(0, Customer::count());
    }

    public static function scopedRoutes(): array
    {
        return [['metadata'], ['rows'], ['confirm'], ['refresh']];
    }

    #[DataProvider('scopedRoutes')]
    public function test_foreign_and_missing_uuid_are_indistinguishable_and_do_not_consume_quota(string $route): void
    {
        $batch = $this->prepare();
        $before = $batch->fresh()->getRawOriginal();
        $attempts = DB::table('import_attempts')->count();
        $other = Organization::factory()->create();
        $this->actor->organizations()->attach($other, ['role' => 'admin']);
        $this->actor->update(['current_organization_id' => $other->id]);
        $this->actingAs($this->actor);
        $response = $this->callRoute($route, $batch->id)->assertNotFound();
        $missing = $this->callRoute($route, '00000000-0000-4000-8000-000000000000')->assertNotFound();
        foreach ([$response, $missing] as $rejected) {
            $this->assertStringNotContainsString('private@example.test', $rejected->getContent());
            $this->assertStringNotContainsString($batch->private_path, $rejected->getContent());
        }
        $this->assertSame($before, ImportBatch::withoutGlobalScope('organization')->findOrFail($batch->id)->getRawOriginal());
        $this->assertSame($attempts, DB::table('import_attempts')->count());
        $this->assertSame(0, Customer::withoutGlobalScope('organization')->count());
    }

    #[DataProvider('routes')]
    public function test_every_import_route_rechecks_suspended_status_and_revoked_membership(string $route): void
    {
        $batch = $this->prepare();
        $before = $batch->fresh()->getRawOriginal();
        $this->actingAs($this->actor);
        $this->organization->update(['status' => 'suspended']);
        $this->callRoute($route, $batch->id)->assertForbidden();
        $this->organization->update(['status' => 'active']);
        $this->actor->update(['current_organization_id' => $this->organization->id]);
        $this->actor->organizations()->detach($this->organization->id);
        $this->callRoute($route, $batch->id)->assertForbidden();
        $this->assertSame($before, ImportBatch::withoutGlobalScope('organization')->findOrFail($batch->id)->getRawOriginal());
        $this->assertSame(1, DB::table('import_attempts')->count());
        $this->assertSame(0, Customer::withoutGlobalScope('organization')->count());
    }

    public function test_same_tenant_admin_can_read_refresh_and_confirm_without_replacing_uploader(): void
    {
        $batch = $this->prepare();
        $another = User::factory()->create();
        $this->actingAs($another);
        $metadata = $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('state', 'ready')->assertJsonPath('can_confirm', true)->assertJsonPath('summary', null);
        $this->assertSame(['id', 'state', 'revision', 'expires_at', 'entity_type', 'sheet_name', 'counts', 'can_confirm', 'summary'], array_keys($metadata->json()));
        $this->assertStringNotContainsString($batch->file_hash, $metadata->getContent());
        $this->assertStringNotContainsString($batch->revision_hash, $metadata->getContent());
        $this->assertStringNotContainsString($batch->private_path, $metadata->getContent());
        $this->assertStringNotContainsString('private@example.test', $metadata->getContent());
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.values.email', 'private@example.test');
        $this->postJson('/api/imports/'.$batch->id.'/refresh')->assertOk()->assertJsonPath('revision', 2);
        $summary = $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 2])->assertOk()->assertJsonPath('created', 1)->json();
        $this->assertSame($this->actor->id, $batch->fresh()->uploaded_by);
        $this->assertSame($another->id, $batch->fresh()->confirmed_by);
        $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('summary', $summary)->assertJsonPath('can_confirm', false);
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertOk()->assertJsonPath('data.0.values.name', 'Ana');
        $this->assertSame(1, DB::table('import_attempts')->where('operation', 'upload')->count());
    }

    public function test_all_5000_lines_are_reviewable_in_fixed_100_row_pages_in_physical_order(): void
    {
        $rows = '';
        for ($index = 0; $index < 5000; $index++) {
            $rows .= 'Client '.$index.','.('119'.str_pad((string) $index, 8, '0', STR_PAD_LEFT)).",,,\n";
        }
        $batch = $this->prepare($rows);
        // An obsolete revision cannot leak into the current preview.
        $batch->rows()->create(['revision' => 0, 'line_number' => 99999, 'classification' => 'error', 'values' => ['name' => 'OBSOLETE'], 'reasons' => []]);
        $this->actingAs($this->actor);
        $seen = [];
        for ($page = 1; $page <= 50; $page++) {
            $response = $this->getJson('/api/imports/'.$batch->id.'/rows?page='.$page.'&per_page=5000')->assertOk()->assertJsonPath('current_page', $page)->assertJsonPath('per_page', 100)->assertJsonPath('total', 5000)->assertJsonPath('last_page', 50)->assertJsonCount(100, 'data');
            $data = $response->json('data');
            foreach ($data as $row) {
                $this->assertSame(['line_number', 'classification', 'values', 'reasons'], array_keys($row));
            }
            $this->assertSame(range(($page - 1) * 100 + 2, $page * 100 + 1), array_column($data, 'line_number'));
            $this->assertSame('Client '.(($page - 1) * 100), $data[0]['values']['name']);
            $seen = array_merge($seen, array_column($data, 'line_number'));
        }
        $this->assertSame(range(2, 5001), $seen);
        $this->getJson('/api/imports/'.$batch->id.'/rows?page=51')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total', 5000);
        $this->assertSame(1, DB::table('import_attempts')->count());
        $this->assertSame(0, Customer::count());
    }

    public function test_rows_preserve_exact_values_classifications_and_field_reason_codes(): void
    {
        $batch = $this->prepare("Ana,11999998888,private@example.test,,notes\nAgain,11999998888,,,\nBad,12,,,\n");
        $this->actingAs($this->actor);
        $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('counts', ['considered' => 3, 'create' => 1, 'duplicate' => 1, 'error' => 1])->assertJsonPath('can_confirm', false);
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertOk()->assertJsonPath('data', [
            ['line_number' => 2, 'classification' => 'create', 'values' => ['name' => 'Ana', 'phone' => '11999998888', 'email' => 'private@example.test', 'birth_date' => null, 'notes' => 'notes'], 'reasons' => []],
            ['line_number' => 3, 'classification' => 'duplicate', 'values' => ['name' => 'Again', 'phone' => '11999998888', 'email' => null, 'birth_date' => null, 'notes' => null], 'reasons' => ['phone' => 'duplicate_in_file']],
            ['line_number' => 4, 'classification' => 'error', 'values' => ['name' => 'Bad', 'phone' => '12', 'email' => null, 'birth_date' => null, 'notes' => null], 'reasons' => ['phone' => 'invalid_phone']],
        ]);
        $this->assertSame(0, Customer::count());
        $this->assertSame(1, DB::table('import_attempts')->count());
    }

    public function test_metadata_applies_24h_expiration_without_scheduler_and_rows_return_conflict(): void
    {
        $batch = $this->prepare();
        $this->actingAs($this->actor);
        $this->travel(24)->hours();
        Log::spy();
        $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('state', 'expired')->assertJsonPath('can_confirm', false)->assertJsonPath('summary', null);
        $this->assertSame('expired', $batch->fresh()->state);
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertStatus(409)->assertExactJson(['message' => 'preview_expired', 'code' => 'preview_expired']);
        $this->assertSame(1, $batch->rows()->count());
        Storage::disk('local')->assertExists($batch->private_path);
        Log::shouldHaveReceived('info')->once()->with('import.confirm_result', ['import_id' => $batch->id, 'organization_id' => $this->organization->id, 'actor_id' => $this->actor->id, 'entity_type' => 'customers', 'state' => 'expired', 'counts' => $batch->counts]);
    }

    public function test_rows_alone_apply_expiration_and_purged_content_has_precedence_over_expired(): void
    {
        $batch = $this->prepare();
        $this->actingAs($this->actor);
        $this->travel(24)->hours();
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertStatus(409)->assertJsonPath('code', 'preview_expired');
        $this->assertSame('expired', $batch->fresh()->state);
        $this->travel(23)->hours();
        app(PurgeImportsAction::class)->execute();
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertStatus(410)->assertExactJson(['message' => 'content_purged', 'code' => 'content_purged']);
        $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('state', 'expired')->assertJsonPath('can_confirm', false);
        $this->assertSame(0, Customer::count());
    }

    public function test_confirmed_rows_remain_readable_after_24h_and_summary_survives_real_purge(): void
    {
        $batch = $this->prepare();
        $summary = app(ConfirmImportAction::class)->execute($batch->id, 1, $this->actor->id);
        $this->actingAs($this->actor);
        $this->travel(25)->hours();
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertOk()->assertJsonPath('data.0.values.name', 'Ana');
        $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('summary', $summary)->assertJsonPath('state', 'confirmed');
        $this->travel(22)->hours();
        app(PurgeImportsAction::class)->execute();
        $this->getJson('/api/imports/'.$batch->id.'/rows')->assertStatus(410)->assertJsonPath('code', 'content_purged');
        $this->getJson('/api/imports/'.$batch->id)->assertOk()->assertJsonPath('summary', $summary)->assertJsonPath('can_confirm', false);
        $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 999])->assertOk()->assertExactJson($summary);
        $this->assertSame(1, Customer::count());
    }

    public function test_page_validation_uses_existing_envelope_and_does_not_touch_retention(): void
    {
        $batch = $this->prepare();
        $this->actingAs($this->actor);
        $before = $batch->fresh()->getRawOriginal();
        foreach (['0', '-1', 'invalid'] as $page) {
            $this->getJson('/api/imports/'.$batch->id.'/rows?page='.$page)->assertUnprocessable()->assertJsonPath('code', 'invalid_envelope')->assertJsonValidationErrors('page');
        }
        $this->assertSame($before, $batch->fresh()->getRawOriginal());
        $this->assertSame(1, DB::table('import_attempts')->count());
    }
}
