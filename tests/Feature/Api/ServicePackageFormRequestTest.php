<?php

namespace Tests\Feature\Api;

use App\Http\Requests\StoreServicePackagePurchaseRequest;
use App\Http\Requests\StoreServicePackageTemplateRequest;
use App\Http\Requests\UpdateServicePackageTemplateRequest;
use App\Http\Requests\UsePackageSessionRequest;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ServicePackageFormRequestTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected ServicePackageTemplate $activeTemplate;

    protected ServicePackageTemplate $inactiveTemplate;

    protected Customer $customer;

    protected ServicePackagePurchase $purchase;

    protected Appointment $appointment;

    protected DailyServiceEntry $dailyEntry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->activeTemplate = ServicePackageTemplate::factory()->create(['is_active' => true]);
        $this->inactiveTemplate = ServicePackageTemplate::factory()->create(['is_active' => false]);
        $this->customer = Customer::factory()->create();
        $this->purchase = ServicePackagePurchase::factory()->create(['customer_id' => $this->customer->id]);
        $this->appointment = Appointment::factory()->create(['customer_id' => $this->customer->id]);
        $this->dailyEntry = DailyServiceEntry::factory()->create(['customer_id' => $this->customer->id]);
    }

    protected function validateRequest(string $requestClass, array $data): \Illuminate\Validation\Validator
    {
        $request = new $requestClass;
        $request->replace($data);
        $validator = Validator::make($data, $request->rules(), $request->messages());

        if (method_exists($request, 'withValidator')) {
            $request->withValidator($validator);
        }

        return $validator;
    }

    public function test_store_template_request_rejects_missing_name(): void
    {
        $validator = $this->validateRequest(StoreServicePackageTemplateRequest::class, [
            'sessions_quantity' => 4,
            'price' => 100.00,
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('name', $validator->errors()->toArray());
    }

    public function test_store_template_request_rejects_sessions_quantity_less_than_1(): void
    {
        $validator = $this->validateRequest(StoreServicePackageTemplateRequest::class, [
            'name' => 'Pacote Teste',
            'sessions_quantity' => 0,
            'price' => 100.00,
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('sessions_quantity', $validator->errors()->toArray());
    }

    public function test_store_template_request_rejects_sessions_quantity_greater_than_100(): void
    {
        $validator = $this->validateRequest(StoreServicePackageTemplateRequest::class, [
            'name' => 'Pacote Teste',
            'sessions_quantity' => 101,
            'price' => 100.00,
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('sessions_quantity', $validator->errors()->toArray());
    }

    public function test_store_template_request_rejects_negative_price(): void
    {
        $validator = $this->validateRequest(StoreServicePackageTemplateRequest::class, [
            'name' => 'Pacote Teste',
            'sessions_quantity' => 4,
            'price' => -50.00,
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('price', $validator->errors()->toArray());
    }

    public function test_store_template_request_accepts_valid_data(): void
    {
        $validator = $this->validateRequest(StoreServicePackageTemplateRequest::class, [
            'name' => 'Pacote Manicure',
            'sessions_quantity' => 4,
            'price' => 120.00,
            'is_active' => true,
        ]);

        $this->assertFalse($validator->fails());
    }

    public function test_update_template_request_accepts_partial_updates(): void
    {
        $requestClass = UpdateServicePackageTemplateRequest::class;
        $request = new $requestClass;
        $rules = $request->rules();

        $this->assertContains('sometimes', $rules['name']);
        $this->assertContains('sometimes', $rules['sessions_quantity']);
        $this->assertContains('sometimes', $rules['price']);
    }

    public function test_store_purchase_request_rejects_invalid_customer_id(): void
    {
        $validator = $this->validateRequest(StoreServicePackagePurchaseRequest::class, [
            'customer_id' => 99999,
            'package_template_id' => $this->activeTemplate->id,
            'payment_method' => 'pix',
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('customer_id', $validator->errors()->toArray());
    }

    public function test_store_purchase_request_rejects_inactive_template(): void
    {
        $validator = $this->validateRequest(StoreServicePackagePurchaseRequest::class, [
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->inactiveTemplate->id,
            'payment_method' => 'pix',
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('package_template_id', $validator->errors()->toArray());
    }

    public function test_store_purchase_request_rejects_invalid_payment_method(): void
    {
        $validator = $this->validateRequest(StoreServicePackagePurchaseRequest::class, [
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->activeTemplate->id,
            'payment_method' => 'bitcoin',
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('payment_method', $validator->errors()->toArray());
    }

    public function test_store_purchase_request_accepts_valid_data(): void
    {
        $validator = $this->validateRequest(StoreServicePackagePurchaseRequest::class, [
            'customer_id' => $this->customer->id,
            'package_template_id' => $this->activeTemplate->id,
            'payment_method' => 'credit',
        ]);

        $this->assertFalse($validator->fails());
    }

    public function test_use_package_session_request_requires_appointment_or_daily_entry(): void
    {
        $validator = $this->validateRequest(UsePackageSessionRequest::class, [
            'purchase_id' => $this->purchase->id,
        ]);

        $this->assertTrue($validator->fails());
    }

    public function test_use_package_session_request_accepts_appointment_id(): void
    {
        $validator = $this->validateRequest(UsePackageSessionRequest::class, [
            'purchase_id' => $this->purchase->id,
            'appointment_id' => $this->appointment->id,
        ]);

        $this->assertFalse($validator->fails());
    }

    public function test_use_package_session_request_accepts_daily_entry_id(): void
    {
        $validator = $this->validateRequest(UsePackageSessionRequest::class, [
            'purchase_id' => $this->purchase->id,
            'daily_entry_id' => $this->dailyEntry->id,
        ]);

        $this->assertFalse($validator->fails());
    }

    public function test_use_package_session_request_rejects_non_existent_purchase_id(): void
    {
        $validator = $this->validateRequest(UsePackageSessionRequest::class, [
            'purchase_id' => 99999,
            'appointment_id' => 1,
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('purchase_id', $validator->errors()->toArray());
    }
}
