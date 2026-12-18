<?php

namespace Tests\Feature\Activation;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Events\AppointmentCreated;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\SeedsBasicPlan;
use Tests\TestCase;

class PublicCustomerGuardTest extends TestCase
{
    use RefreshDatabase, SeedsBasicPlan;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([AppointmentCreated::class]);
        $this->organization->update(['slug' => 'public-guard', 'plan' => 'basic']);
        $professional = Professional::factory()->create(['active' => true]);
        $service = Service::factory()->create(['active' => true, 'duration_minutes' => 60]);
        BusinessHour::factory()->create(['day_of_week' => 2, 'opens_at' => '09:00', 'closes_at' => '11:00']);
        $this->payload = ['professional_id' => $professional->id, 'service_id' => $service->id, 'date' => now()->next(Carbon::TUESDAY)->toDateString(), 'starts_at' => '09:00', 'name' => 'Input', 'phone' => '11999998888', 'email' => 'input@example.test', 'consent' => true];
    }

    public function test_normalized_legacy_customer_is_reused_without_overwrite_or_public_pii(): void
    {
        $customer = Customer::factory()->create(['name' => 'SECRET NAME', 'phone' => '+55 (11) 99999-8888', 'email' => 'secret@example.test', 'active' => false]);
        $before = $customer->fresh()->getRawOriginal();
        $response = $this->postJson('/api/public/public-guard/appointments', $this->payload)->assertCreated();
        $this->assertSame(['id', 'appointment_date', 'starts_at', 'ends_at', 'service', 'professional'], array_keys($response->json()));
        $this->assertStringNotContainsString('SECRET', $response->getContent());
        $this->assertStringNotContainsString('secret@example.test', $response->getContent());
        $this->assertSame($customer->id, Appointment::firstOrFail()->customer_id);
        $this->assertSame($customer->id, CustomerConsent::firstOrFail()->customer_id);
        $this->assertSame($before, $customer->fresh()->getRawOriginal());
        $this->assertSame(1, Customer::count());
        Event::assertDispatched(AppointmentCreated::class, fn () => ! OrganizationWriteGuard::isActive($this->organization->id));
    }

    public function test_public_creation_over_1000_customers_does_not_reuse_other_tenant_or_restore_deleted(): void
    {
        Customer::factory()->count(1001)->create(['phone' => '11900000000']);
        $deleted = Customer::factory()->create(['phone' => '+55 (11) 99999-8888']);
        $deleted->delete();
        $other = Customer::factory()->create(['organization_id' => Organization::factory()->create()->id, 'phone' => '11999998888']);
        $this->postJson('/api/public/public-guard/appointments', $this->payload)->assertCreated();
        $created = Appointment::firstOrFail()->customer;
        $this->assertNotSame($deleted->id, $created->id);
        $this->assertNotSame($other->id, $created->id);
        $this->assertSame($this->organization->id, $created->organization_id);
        $this->assertSame('Input', $created->name);
        $this->assertTrue($deleted->fresh()->trashed());
        $this->assertSame(1002, Customer::count());
        $this->assertSame(1, CustomerConsent::count());
    }

    public function test_non_normalizable_phone_keeps_permissive_validation_and_exact_reuse(): void
    {
        $existing = Customer::factory()->create(['phone' => 'abc123']);
        Customer::factory()->create(['phone' => '123']);
        $before = $existing->fresh()->getRawOriginal();

        $this->postJson('/api/public/public-guard/appointments', array_replace($this->payload, ['phone' => 'abc123']))->assertCreated();

        $this->assertSame($existing->id, Appointment::firstOrFail()->customer_id);
        $this->assertSame($before, $existing->fresh()->getRawOriginal());
        $this->assertSame(2, Customer::count());

        $this->postJson('/api/public/public-guard/appointments', array_replace($this->payload, ['phone' => 'xyz123', 'starts_at' => '10:00']))->assertCreated();

        $created = Appointment::latest('id')->firstOrFail()->customer;
        $this->assertSame('xyz123', $created->phone);
        $this->assertSame('Input', $created->name);
        $this->assertSame(3, Customer::count());
    }

    public function test_suspended_organization_cannot_create_public_customer_or_booking(): void
    {
        $this->organization->update(['status' => 'suspended']);

        $this->postJson('/api/public/public-guard/appointments', $this->payload)->assertNotFound();

        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Appointment::count());
        $this->assertSame(0, CustomerConsent::count());
        Event::assertNotDispatched(AppointmentCreated::class);
    }
}
