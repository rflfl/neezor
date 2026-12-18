<?php

namespace App\Console\Commands;

use App\Domain\Imports\PurgeImportsAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PurgeImportsCommand extends Command
{
    protected $signature = 'imports:purge';

    protected $description = 'Remove retained import content after 47 hours; preserve terminal summaries.';

    public function handle(PurgeImportsAction $action): int
    {
        try {
            $result = $action->execute();
            $this->line(json_encode($result));

            return $result['failures'] > 0 || $result['escalated'] ? self::FAILURE : self::SUCCESS;
        } catch (Throwable) {
            Log::error('import.cleanup_failed', ['code' => 'cleanup_unavailable']);
            $this->error('import_cleanup_unavailable');

            return self::FAILURE;
        }
    }
}
