<?php

namespace App\Domain\Imports;

use App\Models\ImportBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

final class ImportCleanupInventory
{
    /** Private operational data; never log paths or return them through HTTP. */
    public function pending(): array
    {
        $cutoff = now()->subHours(47);
        $items = [];
        $batches = ImportBatch::withoutGlobalScope('organization')->whereNull('purged_at')->get(['id', 'private_path', 'uploaded_at']);
        $known = [];
        foreach ($batches as $batch) {
            if ($batch->private_path !== null) {
                $known[$batch->private_path] = true;
            }
            if ($batch->uploaded_at->lessThanOrEqualTo($cutoff)) {
                $items[] = ['kind' => 'batch', 'id' => $batch->id, 'received_at' => $batch->uploaded_at];
            }
        }
        $disk = Storage::disk('local');
        foreach ($disk->allFiles('imports') as $path) {
            if (isset($known[$path]) || str_starts_with($path, 'imports/reader/')) {
                continue;
            }
            $received = $this->receivedAt(basename($path), fn () => $disk->lastModified($path));
            if ($received->lessThanOrEqualTo($cutoff)) {
                $items[] = ['kind' => 'file', 'path' => $path, 'received_at' => $received];
            }
        }
        // OpenSpout's private workspaces are local, also when a disk root is customized.
        $readerRoot = storage_path('app/private/imports/reader');
        if (File::isDirectory($readerRoot)) {
            foreach (File::directories($readerRoot) as $path) {
                $received = $this->receivedAt(basename($path), fn () => File::lastModified($path));
                if ($received->lessThanOrEqualTo($cutoff)) {
                    $items[] = ['kind' => 'reader', 'path' => $path, 'received_at' => $received];
                }
            }
        }

        return $items;
    }

    public function metrics(array $items): array
    {
        $oldest = $items === [] ? null : min(array_map(fn ($item) => $item['received_at']->getTimestamp(), $items));
        $age = $oldest === null ? 0 : max(0, now()->getTimestamp() - $oldest);

        return ['backlog' => count($items), 'oldest_age_seconds' => $age, 'escalated' => $oldest !== null && $age >= 47 * 3600 + 1800, 'deadline_missed' => $oldest !== null && $age >= 48 * 3600];
    }

    private function receivedAt(string $name, callable $legacyTimestamp): CarbonImmutable
    {
        // New names preserve the upload timestamp even after partial deletes/refresh.
        // Pre-existing unstamped orphans have only their filesystem timestamp available.
        $timestamp = preg_match('/^(\d{10,})-/', $name, $match) ? (int) $match[1] : $legacyTimestamp();

        return CarbonImmutable::createFromTimestamp($timestamp);
    }
}
