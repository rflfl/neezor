<?php

namespace Tests\Feature\Activation;

use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RefreshImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    private function prepare(): ImportBatch
    {
        $response = $this->postJson('/api/imports', ['entity_type' => 'customers', 'file' => UploadedFile::fake()->createWithContent('data.csv', "name,phone,email,birth_date,notes\nAna,11999998888,,,\nBia,11988887777,,,\n")])->assertCreated();

        return ImportBatch::findOrFail($response->json('id'));
    }

    private function refreshImport(ImportBatch $batch, array $data = [])
    {
        return $this->postJson('/api/imports/'.$batch->id.'/refresh', $data);
    }

    public function test_refresh_reclassifies_same_file_preserves_deadlines_and_requires_new_revision(): void
    {
        $batch = $this->prepare();
        $before = $batch->only(['uploaded_at', 'expires_at', 'purge_at', 'private_path', 'file_hash', 'uploaded_by']);
        Customer::factory()->create(['phone' => '+55 (11) 99999-8888']);
        $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 1])->assertStatus(409)->assertJsonPath('code', 'preview_changed');
        $this->travel(23)->hours();
        $this->refreshImport($batch)->assertOk()->assertJsonPath('revision', 2)->assertJsonPath('state', 'ready')->assertJsonPath('counts.create', 1)->assertJsonPath('counts.duplicate', 1);
        $batch->refresh();
        $this->assertEquals($before, $batch->only(array_keys($before)));
        $this->assertSame([2, 2], $batch->rows()->orderBy('line_number')->pluck('revision')->all());
        $this->assertSame(['duplicate', 'create'], $batch->rows()->orderBy('line_number')->pluck('classification')->all());
        $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 1])->assertStatus(409)->assertJsonPath('code', 'revision_mismatch');
        $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 2])->assertOk()->assertJsonPath('created', 1)->assertJsonPath('duplicates', 1);
        $this->assertSame(2, Customer::count());
        $this->assertSame(1, \DB::table('import_attempts')->where('operation', 'upload')->count());
    }

    public function test_expiration_at_24_hours_without_scheduler_and_terminal_states(): void
    {
        $batch = $this->prepare();
        $this->travel(24)->hours();
        Storage::disk('local')->delete($batch->private_path);
        $this->refreshImport($batch)->assertStatus(409)->assertJsonPath('code', 'preview_expired');
        $this->assertSame('expired', $batch->fresh()->state);
        $this->assertSame(1, $batch->fresh()->revision);
        $this->assertSame(0, Customer::count());
    }

    public function test_confirmed_cannot_refresh_and_replay_survives_expiration(): void
    {
        $batch = $this->prepare();
        $summary = $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 1])->assertOk()->json();
        $this->travel(3)->days();
        $batch->rows()->delete();
        Storage::disk('local')->delete($batch->private_path);
        $this->refreshImport($batch)->assertStatus(409)->assertJsonPath('code', 'preview_changed');
        $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => 99])->assertOk()->assertExactJson($summary);
        $this->assertSame('confirmed', $batch->fresh()->state);
    }

    public function test_missing_original_is_recoverable_without_partial_revision_or_replacement(): void
    {
        $batch = $this->prepare();
        $content = Storage::disk('local')->get($batch->private_path);
        Storage::disk('local')->delete($batch->private_path);
        $this->refreshImport($batch)->assertStatus(503)->assertExactJson(['message' => 'import_unavailable', 'code' => 'import_unavailable']);
        $this->assertSame('failed', $batch->fresh()->state);
        $this->assertSame(1, $batch->fresh()->revision);
        $this->assertSame(2, $batch->rows()->count());
        $this->refreshImport($batch, ['file' => UploadedFile::fake()->createWithContent('new.csv', 'other')])->assertUnprocessable();
        Storage::disk('local')->put($batch->private_path, $content);
        $this->refreshImport($batch)->assertOk()->assertJsonPath('revision', 2)->assertJsonPath('counts.create', 2);
        $this->assertNull($batch->fresh()->failure_code);
        $this->assertSame(0, Customer::count());
    }

    public function test_refresh_authorization_and_tenant_isolation(): void
    {
        $batch = $this->prepare();
        $other = Organization::factory()->create();
        $user = User::factory()->create();
        $user->organizations()->attach($other, ['role' => 'admin']);
        $user->update(['current_organization_id' => $other->id]);
        $this->actingAs($user);
        $this->refreshImport($batch)->assertNotFound();
        $user->organizations()->updateExistingPivot($other->id, ['role' => 'attendant']);
        $this->refreshImport($batch)->assertForbidden();
        auth()->logout();
        $this->refreshImport($batch)->assertUnauthorized();
        $this->assertSame(1, ImportBatch::withoutGlobalScopes()->findOrFail($batch->id)->revision);
    }

    public function test_second_row_failure_rolls_back_complete_previous_review(): void
    {
        $batch = $this->prepare();
        $before = $batch->rows()->get()->toArray();
        $events = ImportRow::getEventDispatcher();
        $calls = 0;
        ImportRow::creating(function () use (&$calls) {
            if (++$calls === 2) {
                throw new \RuntimeException('SECRET SQL PII');
            }
        });
        try {
            $this->refreshImport($batch)->assertStatus(503)->assertExactJson(['message' => 'import_unavailable', 'code' => 'import_unavailable']);
        } finally {
            ImportRow::setEventDispatcher($events);
            ImportRow::flushEventListeners();
        }
        $this->assertSame($before, $batch->rows()->get()->toArray());
        $this->assertSame(1, $batch->fresh()->revision);
        $this->assertSame('failed', $batch->fresh()->state);
        $this->assertSame(0, Customer::count());
        $this->refreshImport($batch)->assertOk()->assertJsonPath('revision', 2);
    }
}
