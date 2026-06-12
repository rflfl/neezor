<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\DailyServiceEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AppointmentDailyServiceEntryIdMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_appointments_has_daily_service_entry_id_column(): void
    {
        $this->assertTrue(Schema::hasColumn('appointments', 'daily_service_entry_id'));
    }

    public function test_daily_service_entry_id_is_nullable(): void
    {
        User::factory()->create();

        $appointment = Appointment::factory()->create([
            'daily_service_entry_id' => null,
        ]);

        $this->assertNull($appointment->fresh()->daily_service_entry_id);
    }

    public function test_daily_service_entry_id_has_foreign_key_to_daily_service_entries_with_null_on_delete(): void
    {
        $fks = DB::select('PRAGMA foreign_key_list(appointments)');

        $targetFk = null;
        foreach ($fks as $fk) {
            if ($fk->from === 'daily_service_entry_id') {
                $targetFk = $fk;
                break;
            }
        }

        $this->assertNotNull($targetFk, 'FK on daily_service_entry_id not found');
        $this->assertEquals('daily_service_entries', $targetFk->table);
        $this->assertEquals('id', $targetFk->to);
        $this->assertEquals('SET NULL', $targetFk->on_delete);
    }

    public function test_daily_service_entry_id_has_unique_index(): void
    {
        $indexes = DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'appointments'");
        $uniqueNames = collect($indexes)
            ->filter(fn ($idx) => str_contains((string) $idx->sql, 'UNIQUE') && str_contains((string) $idx->sql, 'daily_service_entry_id'))
            ->pluck('name')
            ->all();

        $this->assertNotEmpty($uniqueNames, 'Unique index on daily_service_entry_id not found');
    }

    public function test_appointment_can_be_linked_to_daily_service_entry(): void
    {
        User::factory()->create();
        $entry = DailyServiceEntry::factory()->create();
        $appointment = Appointment::factory()->create([
            'daily_service_entry_id' => $entry->id,
        ]);

        $this->assertEquals($entry->id, $appointment->fresh()->daily_service_entry_id);
    }

    public function test_two_appointments_cannot_share_the_same_daily_service_entry_id(): void
    {
        User::factory()->create();
        $entry = DailyServiceEntry::factory()->create();

        Appointment::factory()->create([
            'daily_service_entry_id' => $entry->id,
        ]);

        $this->expectException(QueryException::class);

        Appointment::factory()->create([
            'daily_service_entry_id' => $entry->id,
        ]);
    }

    public function test_force_deleting_daily_service_entry_sets_appointment_fk_to_null(): void
    {
        User::factory()->create();
        $entry = DailyServiceEntry::factory()->create();
        $appointment = Appointment::factory()->create([
            'daily_service_entry_id' => $entry->id,
        ]);

        $entry->forceDelete();

        $this->assertNull($appointment->fresh()->daily_service_entry_id);
    }

    public function test_down_drops_column_unique_and_foreign_key(): void
    {
        $this->assertTrue(Schema::hasColumn('appointments', 'daily_service_entry_id'));

        Artisan::call('migrate:rollback', [
            '--path' => 'database/migrations/2026_06_11_212158_add_daily_service_entry_id_to_appointments_table.php',
        ]);

        $this->assertFalse(Schema::hasColumn('appointments', 'daily_service_entry_id'));

        $fks = DB::select('PRAGMA foreign_key_list(appointments)');
        $hasFk = false;
        foreach ($fks as $fk) {
            if ($fk->from === 'daily_service_entry_id') {
                $hasFk = true;
                break;
            }
        }
        $this->assertFalse($hasFk, 'FK on daily_service_entry_id should be dropped');

        Artisan::call('migrate', [
            '--force' => true,
        ]);

        $this->assertTrue(Schema::hasColumn('appointments', 'daily_service_entry_id'));
    }
}
