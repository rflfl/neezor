<?php

namespace Tests\Feature\Api;

use App\Models\CashTransaction;
use App\Models\DailyServiceEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PaymentMethodBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_converts_card_to_credit_on_daily_service_entries(): void
    {
        DailyServiceEntry::factory()->count(3)->create([
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);
        DailyServiceEntry::factory()->count(2)->create([
            'payment_method' => 'pix',
            'payment_status' => 'paid',
        ]);

        $migration = require base_path('database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php');
        $migration->up();

        $this->assertSame(0, DailyServiceEntry::where('payment_method', 'card')->count());
        $this->assertSame(3, DailyServiceEntry::where('payment_method', 'credit')->count());
        $this->assertSame(2, DailyServiceEntry::where('payment_method', 'pix')->count());
    }

    public function test_backfill_is_idempotent(): void
    {
        DailyServiceEntry::factory()->count(2)->create([
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);

        $migration = require base_path('database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php');
        $migration->up();
        $migration->up();

        $this->assertSame(0, DailyServiceEntry::where('payment_method', 'card')->count());
        $this->assertSame(2, DailyServiceEntry::where('payment_method', 'credit')->count());
    }

    public function test_backfill_is_reversible(): void
    {
        DailyServiceEntry::factory()->count(2)->create([
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);

        $migration = require base_path('database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php');
        $migration->up();
        $migration->down();

        $this->assertSame(2, DailyServiceEntry::where('payment_method', 'card')->count());
        $this->assertSame(0, DailyServiceEntry::where('payment_method', 'credit')->count());
    }

    public function test_backfill_runs_on_cash_transactions(): void
    {
        CashTransaction::factory()->count(3)->create([
            'payment_method' => 'card',
        ]);
        CashTransaction::factory()->count(2)->create([
            'payment_method' => 'pix',
        ]);

        $migration = require base_path('database/migrations/2026_06_12_000002_update_payment_method_on_cash_transactions.php');
        $migration->up();

        $this->assertSame(0, CashTransaction::where('payment_method', 'card')->count());
        $this->assertSame(3, CashTransaction::where('payment_method', 'credit')->count());
        $this->assertSame(2, CashTransaction::where('payment_method', 'pix')->count());
    }

    public function test_log_info_is_emitted(): void
    {
        DailyServiceEntry::factory()->count(3)->create([
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);

        Log::spy();

        $migration = require base_path('database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php');
        $migration->up();

        Log::shouldHaveReceived('info')
            ->withArgs(fn (string $message, array $context) =>
                str_contains($message, 'Backfilled')
                && ($context['count'] ?? 0) === 3
                && ($context['table'] ?? '') === 'daily_service_entries'
            );
    }
}
