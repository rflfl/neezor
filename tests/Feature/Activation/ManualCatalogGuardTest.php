<?php

namespace Tests\Feature\Activation;

use App\Domain\Organizations\WriteCatalogAction;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManualCatalogGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendant_keeps_manual_crud_and_duplicates_allowed(): void
    {
        $user = User::factory()->create();
        $user->organizations()->updateExistingPivot(TenantManager::getTenantId(), ['role' => 'attendant']);
        $this->actingAs($user);
        foreach (['customers' => ['name' => 'Same', 'phone' => '11999998888'], 'services' => ['name' => 'Same', 'duration_minutes' => 30, 'price' => 40, 'professional_percentage' => 40, 'salon_percentage' => 60]] as $entity => $values) {
            $first = $this->postJson('/api/'.$entity, $values)->assertCreated()->json('id');
            $this->postJson('/api/'.$entity, $values)->assertCreated();
            $this->putJson('/api/'.$entity.'/'.$first, ['name' => 'Changed'])->assertOk()->assertJsonPath('name', 'Changed');
            $this->deleteJson('/api/'.$entity.'/'.$first)->assertNoContent();
        }
        $this->assertSame(1, Customer::count());
        $this->assertSame(2, Customer::withTrashed()->count());
        $this->assertSame(1, Service::count());
        $this->assertSame(2, Service::withTrashed()->count());
    }

    public function test_percentage_update_uses_current_record_instead_of_bound_snapshot(): void
    {
        $this->actingAs(User::factory()->create());
        $service = Service::factory()->create(['professional_percentage' => 40, 'salon_percentage' => 60]);
        Service::whereKey($service->id)->update(['professional_percentage' => 50, 'salon_percentage' => 50]);
        try {
            app(WriteCatalogAction::class)->execute(Service::class, 'update', ['professional_percentage' => 40], $service->id);
            $this->fail('Current percentages must be validated together.');
        } catch (ValidationException $exception) {
            $this->assertSame(['salon_percentage' => ['A soma dos percentuais deve ser 100%']], $exception->errors());
        }
        $this->assertSame('50.00', $service->fresh()->professional_percentage);
        $this->assertSame('50.00', $service->fresh()->salon_percentage);
    }
}
