<?php

namespace Tests\Feature\Activation;

use App\Domain\Services\ImportServiceNormalizer;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportServiceNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalizing_does_not_change_catalog_or_commission(): void
    {
        $service = Service::factory()->create(['name' => ' Corte  Feminino ', 'price' => 80, 'professional_percentage' => 40, 'salon_percentage' => 60]);
        $this->assertDatabaseCount('service_categories', 1);
        $before = $service->refresh()->getRawOriginal();
        $result = (new ImportServiceNormalizer)->normalize(['name' => $service->name, 'duration' => 30, 'price' => '100,00', 'professional_percentage' => 20, 'salon_percentage' => 80]);
        $this->assertSame('corte feminino', $result['key']);
        $this->assertSame('100.00', $result['values']['price']);
        $this->assertSame('20', $result['values']['professional_percentage']);
        $this->assertSame($before, $service->fresh()->getRawOriginal());
        $this->assertSame(32.0, (float) $service->price * (float) $service->professional_percentage / 100);
        $this->assertDatabaseCount('services', 1);
        $this->assertDatabaseCount('service_categories', 1);
    }
}
