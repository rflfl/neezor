<?php

use App\Domain\Imports\ConfirmImportAction;
use App\Models\Customer;
use App\Models\Organization;
use App\Services\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $config, $directory, $id, $actor, $mode] = $argv;
config(['database.connections.activation_confirm' => json_decode(file_get_contents($config), true), 'database.default' => 'activation_confirm', 'filesystems.disks.local.root' => $directory.'/files']);
TenantManager::setCurrentTenant(Organization::firstOrFail());
$barrier = function (string $name) use ($directory): void {
    file_put_contents($directory.'/'.$name.'.entered', '1');
    $deadline = microtime(true) + 15;
    while (! file_exists($directory.'/'.$name.'.release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('barrier_timeout');
        }
        usleep(10000);
    }
};
if ($mode === 'hold') {
    $entered = false;
    Customer::creating(function () use (&$entered, $barrier): void {
        if (! $entered) {
            $entered = true;
            $barrier('confirm');
        }
    });
}
if ($mode === 'fail') {
    $attempts = 0;
    $failed = false;
    Customer::creating(function () use (&$attempts, &$failed): void {
        if (++$attempts === 2) {
            $failed = true;
            throw new RuntimeException('PRIVATE SQL PII');
        }
    });
    Event::listen(TransactionRolledBack::class, function ($event) use (&$failed, $barrier): void {
        if ($failed && $event->connection->transactionLevel() === 0) {
            $failed = false;
            $barrier('rollback');
        }
    });
}
file_put_contents($directory.'/'.$mode.'.attempt', '1');
echo json_encode(app(ConfirmImportAction::class)->execute($id, 1, (int) $actor));
