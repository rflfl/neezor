<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cash_transactions MODIFY payment_method ENUM('cash','pix','card','credit','debit','mixed') NULL");
        }

        $this->withoutCheckConstraints(function () {
            $count = DB::table('cash_transactions')
                ->where('payment_method', 'card')
                ->update(['payment_method' => 'credit']);

            Log::info('Backfilled payment_method rows from card to credit', [
                'count' => $count,
                'table' => 'cash_transactions',
            ]);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cash_transactions MODIFY payment_method ENUM('cash','pix','credit','debit','mixed') NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cash_transactions MODIFY payment_method ENUM('cash','pix','card','credit','debit','mixed') NULL");
        }

        $this->withoutCheckConstraints(function () {
            DB::table('cash_transactions')
                ->where('payment_method', 'credit')
                ->update(['payment_method' => 'card']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cash_transactions MODIFY payment_method ENUM('cash','pix','card','mixed') NULL");
        }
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
