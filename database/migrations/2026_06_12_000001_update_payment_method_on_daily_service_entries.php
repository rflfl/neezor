<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('daily_service_entries', 'idx_daily_service_entries_org_status_date_method')) {
            Schema::table('daily_service_entries', function ($table) {
                $table->index(
                    ['organization_id', 'payment_status', 'service_date', 'payment_method'],
                    'idx_daily_service_entries_org_status_date_method'
                );
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE daily_service_entries MODIFY payment_method ENUM('cash','pix','card','credit','debit','mixed') NULL");
        }

        $this->withoutCheckConstraints(function () {
            $count = DB::table('daily_service_entries')
                ->where('payment_method', 'card')
                ->update(['payment_method' => 'credit']);

            Log::info('Backfilled payment_method rows from card to credit', [
                'count' => $count,
                'table' => 'daily_service_entries',
            ]);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE daily_service_entries MODIFY payment_method ENUM('cash','pix','credit','debit','mixed') NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE daily_service_entries MODIFY payment_method ENUM('cash','pix','card','credit','debit','mixed') NULL");
        }

        $this->withoutCheckConstraints(function () {
            DB::table('daily_service_entries')
                ->where('payment_method', 'credit')
                ->update(['payment_method' => 'card']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE daily_service_entries MODIFY payment_method ENUM('cash','pix','card','mixed') NULL");
        }

        Schema::table('daily_service_entries', function ($table) {
            $table->dropIndex('idx_daily_service_entries_org_status_date_method');
        });
    }

    private function withoutCheckConstraints(callable $callback): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA ignore_check_constraints = ON');
        }

        try {
            $callback();
        } finally {
            if (DB::getDriverName() === 'sqlite') {
                DB::statement('PRAGMA ignore_check_constraints = OFF');
            }
        }
    }
};
