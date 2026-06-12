<?php

namespace Tests\Feature\Api;

use App\Models\DailyServiceEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DailyServiceEntryOriginalAppointmentPriceMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_service_entries_has_original_appointment_price_column(): void
    {
        $this->assertTrue(Schema::hasColumn('daily_service_entries', 'original_appointment_price'));
    }

    public function test_original_appointment_price_is_nullable(): void
    {
        User::factory()->create();

        $entry = DailyServiceEntry::factory()->create([
            'original_appointment_price' => null,
        ]);

        $this->assertNull($entry->fresh()->original_appointment_price);
    }

    public function test_original_appointment_price_accepts_decimal_values(): void
    {
        $entry = DailyServiceEntry::factory()->create([
            'original_appointment_price' => 123.45,
        ]);

        $this->assertEquals('123.45', (string) $entry->fresh()->original_appointment_price);
    }

    public function test_down_drops_the_original_appointment_price_column(): void
    {
        $this->assertTrue(Schema::hasColumn('daily_service_entries', 'original_appointment_price'));

        Artisan::call('migrate:rollback', [
            '--path' => 'database/migrations/2026_06_11_120000_add_original_appointment_price_to_daily_service_entries_table.php',
        ]);

        $this->assertFalse(Schema::hasColumn('daily_service_entries', 'original_appointment_price'));

        Artisan::call('migrate', [
            '--force' => true,
        ]);
    }
}
