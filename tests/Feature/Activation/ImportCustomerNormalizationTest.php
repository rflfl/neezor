<?php

namespace Tests\Feature\Activation;

use App\Domain\Customers\ImportCustomerNormalizer;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportCustomerNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_key_is_comparable_without_mutating_customer(): void
    {
        $customer = Customer::factory()->create(['phone' => '+55 (11) 99999-8888', 'email' => 'old@example.test', 'notes' => '=1+1']);
        $before = $customer->refresh()->getRawOriginal();
        $result = (new ImportCustomerNormalizer)->normalize(['name' => '=1+1', 'phone' => $customer->phone]);
        $this->assertSame('11999998888', $result['key']);
        $this->assertSame('=1+1', $result['values']['name']);
        $this->assertSame([], $result['reasons']);
        $this->assertSame($before, $customer->fresh()->getRawOriginal());
        $this->assertDatabaseCount('customers', 1);
    }
}
