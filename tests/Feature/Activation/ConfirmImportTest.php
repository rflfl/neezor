<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ImportAttemptQuota;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ConfirmImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    private function prepare(string $rows = "Ana,11999998888,,,\nBia,11988887777,,,\n", string $entity = 'customers'): ImportBatch
    {
        $header = $entity === 'customers' ? 'name,phone,email,birth_date,notes' : 'name,duration,price,professional_percentage,salon_percentage';
        $response = $this->postJson('/api/imports', ['entity_type' => $entity, 'file' => UploadedFile::fake()->createWithContent('data.csv', $header."\n".$rows)])->assertCreated();

        return ImportBatch::findOrFail($response->json('id'));
    }

    private function confirm(ImportBatch $batch, int $revision = 1)
    {
        return $this->postJson('/api/imports/'.$batch->id.'/confirm', ['revision' => $revision]);
    }

    public function test_two_created_one_duplicate_and_replay_after_purge_is_exact(): void
    {
        $original = Customer::factory()->create(['name' => 'Original', 'phone' => '+55 (11) 97777-6666', 'active' => false]);
        $original->delete();
        $before = $original->fresh()->getRawOriginal();
        $batch = $this->prepare("Ana,11999998888,,,\nBia,11988887777,,,\nOld,11977776666,,,\n");
        $response = $this->confirm($batch)->assertOk()->assertJsonPath('considered', 3)->assertJsonPath('created', 2)->assertJsonPath('duplicates', 1)->assertJsonPath('entity_type', 'customers')->assertJsonPath('state', 'confirmed');
        $this->assertSame(3, Customer::withTrashed()->count());
        $this->assertSame($before, $original->fresh()->getRawOriginal());
        $this->assertSame(auth()->id(), $batch->fresh()->confirmed_by);
        $summary = $response->json();
        Storage::disk('local')->delete($batch->private_path);
        $batch->rows()->delete();
        $this->travel(3)->days();
        $this->confirm($batch, 99)->assertOk()->assertExactJson($summary);
        $this->assertSame($summary, $batch->fresh()->summary);
        $this->assertSame(3, Customer::withTrashed()->count());
    }

    public function test_resending_same_file_is_all_duplicate(): void
    {
        $this->confirm($this->prepare())->assertOk();
        $again = $this->prepare();
        $this->assertSame(['considered' => 2, 'create' => 0, 'duplicate' => 2, 'error' => 0], $again->counts);
        $this->confirm($again)->assertStatus(422)->assertJsonPath('code', 'nothing_to_create');
    }

    public static function conflicts(): array
    {
        return [['revision', 'revision_mismatch'], ['expired', 'preview_expired'], ['duplicate', 'preview_changed'], ['rows', 'preview_changed'], ['file', 'preview_changed']];
    }

    #[DataProvider('conflicts')]
    public function test_conflicts_are_atomic(string $change, string $code): void
    {
        $batch = $this->prepare();
        if ($change === 'expired') {
            $this->travel(24)->hours();
        }
        if ($change === 'duplicate') {
            Customer::factory()->create(['phone' => '+55 (11) 99999-8888']);
        }
        if ($change === 'rows') {
            $batch->rows()->first()->update(['values' => ['name' => 'tampered', 'phone' => '11999998888']]);
        }
        if ($change === 'file') {
            Storage::disk('local')->put($batch->private_path, 'changed');
        }
        $this->confirm($batch, $change === 'revision' ? 2 : 1)->assertStatus(409)->assertJsonPath('code', $code);
        $this->assertSame($change === 'duplicate' ? 1 : 0, Customer::count());
        $this->assertNull($batch->fresh()->confirmed_at);
        $this->assertSame($change === 'expired' ? 'expired' : ($change === 'revision' ? 'ready' : 'stale'), $batch->fresh()->state);
    }

    public function test_errors_block_confirmation(): void
    {
        $batch = $this->prepare("Bad,12,,,\nAna,11999998888,,,\n");
        $this->confirm($batch)->assertStatus(422)->assertJsonPath('code', 'preview_has_errors');
        $this->assertSame(0, Customer::count());
    }

    public static function capacities(): array
    {
        return [[1, 409, 0], [2, 200, 0], [null, 200, 0], [2, 409, 1]];
    }

    #[DataProvider('capacities')]
    public function test_service_capacity_checks_entire_batch_using_current_plan(?int $cap, int $status, int $usage): void
    {
        $plan = Plan::factory()->create(['features' => ['max_services' => 100]]);
        Subscription::factory()->create(['organization_id' => TenantManager::getTenantId(), 'plan_id' => $plan->id]);
        if ($usage > 0) {
            Service::factory()->create(['name' => 'Existing']);
        }
        $batch = $this->prepare("Corte,30,40.00,40,60\nUnhas,30,50.00,40,60\n", 'services');
        $plan->update(['features' => ['max_services' => $cap]]);
        $response = $this->confirm($batch)->assertStatus($status);
        $this->assertSame($usage + ($status === 200 ? 2 : 0), Service::count());
        if ($status === 409) {
            $response->assertJsonPath('code', 'preview_changed');
        } else {
            $response->assertJsonPath('created', 2);
            $this->assertSame('40.00', Service::first()->price);
        }
    }

    public function test_second_insert_failure_rolls_back_and_records_recoverable_failure(): void
    {
        $batch = $this->prepare();
        $attempts = 0;
        Log::shouldReceive('warning')->once()->with('import.confirm_failed', \Mockery::on(fn ($context) => array_keys($context) === ['import_id', 'organization_id', 'actor_id', 'entity_type', 'state', 'counts', 'code'] && $context['code'] === 'confirm_failed'));
        Customer::creating(function () use (&$attempts): void {
            if (++$attempts === 2) {
                throw new RuntimeException('SECRET SQL PII');
            }
        });
        try {
            $this->confirm($batch)->assertStatus(503)->assertExactJson(['message' => 'import_unavailable', 'code' => 'import_unavailable']);
            $this->assertSame(0, Customer::count());
            $this->assertSame('failed', $batch->fresh()->state);
            $this->assertSame('confirm_failed', $batch->fresh()->failure_code);
            $this->assertNull($batch->fresh()->confirmed_at);
            Storage::disk('local')->assertExists($batch->private_path);
        } finally {
            Customer::flushEventListeners();
        }
    }

    public function test_auth_revision_and_cross_tenant_contracts(): void
    {
        $batch = $this->prepare();
        $this->postJson('/api/imports/'.$batch->id.'/confirm', [])->assertStatus(422)->assertJsonPath('code', 'invalid_envelope');
        $other = Organization::factory()->create();
        $user = User::factory()->create();
        $user->organizations()->attach($other, ['role' => 'admin']);
        $user->update(['current_organization_id' => $other->id]);
        $this->actingAs($user);
        $this->confirm($batch)->assertNotFound();
        $user->organizations()->updateExistingPivot($other->id, ['role' => 'attendant']);
        $this->confirm($batch)->assertForbidden();
        auth()->logout();
        $this->confirm($batch)->assertUnauthorized();
        $this->assertSame(0, Customer::withoutGlobalScopes()->count());
    }

    public function test_confirmation_quota_rejects_without_writes(): void
    {
        $batch = $this->prepare();
        for ($i = 0; $i < 30; $i++) {
            app(ImportAttemptQuota::class)->admit(TenantManager::getTenantId(), auth()->id(), 'confirm');
        }
        $this->confirm($batch)->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('code', 'import_rate_limit');
        $this->assertSame(0, Customer::count());
        $this->assertSame('ready', $batch->fresh()->state);
    }

    public function test_confirming_admin_is_recorded_and_logs_only_safe_metadata(): void
    {
        $batch = $this->prepare();
        $author = $batch->uploaded_by;
        $admin = User::factory()->create();
        $this->actingAs($admin);
        Log::shouldReceive('info')->once()->with('import.confirm_result', ['import_id' => $batch->id, 'organization_id' => $batch->organization_id, 'actor_id' => $admin->id, 'entity_type' => 'customers', 'state' => 'confirmed', 'counts' => $batch->counts]);
        $this->confirm($batch)->assertOk()->assertJsonPath('created', 2);
        $this->assertSame($author, $batch->fresh()->uploaded_by);
        $this->assertSame($admin->id, $batch->fresh()->confirmed_by);
    }

    public function test_expiration_logs_actor_type_state_and_counts_without_content(): void
    {
        $batch = $this->prepare();
        Log::shouldReceive('info')->once()->with('import.confirm_result', ['import_id' => $batch->id, 'organization_id' => $batch->organization_id, 'actor_id' => auth()->id(), 'entity_type' => 'customers', 'state' => 'expired', 'counts' => $batch->counts]);
        $this->travel(24)->hours();
        $this->confirm($batch)->assertStatus(409)->assertJsonPath('code', 'preview_expired');
        $this->assertSame('expired', $batch->fresh()->state);
        $this->assertSame(0, Customer::count());
    }

    public static function existingCustomers(): array
    {
        return [[100], [1000]];
    }

    #[DataProvider('existingCustomers')]
    public function test_basic_customers_are_unlimited(int $existing): void
    {
        Plan::factory()->create(['slug' => 'basic']);
        TenantManager::getCurrentTenant()->update(['plan' => 'basic']);
        Customer::factory()->count($existing)->create(['phone' => '11888887777']);
        $batch = $this->prepare();
        $this->confirm($batch)->assertOk()->assertJsonPath('created', 2);
        $this->assertSame($existing + 2, Customer::count());
    }
}
