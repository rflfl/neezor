<?php

namespace App\Console\Commands;

use App\Domain\Imports\CheckImportCleanupAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CheckImportCleanupCommand extends Command
{
    protected $signature = 'imports:check-cleanup';

    protected $description = 'Check import cleanup heartbeat/backlog; run independently of the Laravel scheduler.';

    public function handle(CheckImportCleanupAction $action): int
    {
        try {
            $result = $action->execute();
            $this->line(json_encode($result));

            return $result['healthy'] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            Log::critical('import.cleanup_health', ['code' => 'health_unavailable']);
            $this->error('import_cleanup_unavailable');

            return self::FAILURE;
        }
    }
}
