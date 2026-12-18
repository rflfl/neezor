<?php

namespace App\Domain\Imports;

use App\Domain\Customers\ImportCustomerNormalizer;
use App\Domain\Services\ImportServiceNormalizer;

final class ImportReviewParser
{
    public function __construct(private XlsxAdapter $xlsx = new XlsxAdapter, private ImportDuplicateKeys $duplicates = new ImportDuplicateKeys) {}

    public function parse(string $path, string $format, string $entity, int $organizationId, ?int $receivedAt = null): array
    {
        if (! isset(ImportTemplate::HEADERS[$entity]) || ! in_array($format, ['csv', 'xlsx'], true)) {
            throw new ImportFileException('invalid_format');
        }
        if (filesize($path) > 5 * 1024 * 1024) {
            throw new ImportFileException('file_size_limit');
        }
        $existing = $this->duplicates->forOrganization($entity, $organizationId);
        $seen = [];
        $rows = [];
        $counts = ['considered' => 0, 'create' => 0, 'duplicate' => 0, 'error' => 0];
        $headers = null;
        $normalizer = $entity === 'customers' ? new ImportCustomerNormalizer : new ImportServiceNormalizer;
        $consume = function (array $cells, int $number) use (&$headers, &$rows, &$counts, &$seen, $existing, $entity, $normalizer) {
            if (array_filter($cells, fn ($value) => $value !== null && (! is_string($value) || trim($value) !== '')) === []) {
                return;
            }
            if ($headers === null) {
                $headers = array_map(fn ($cell) => trim((string) $cell), $cells);
                if ($headers !== ImportTemplate::HEADERS[$entity]) {
                    throw new ImportFileException('invalid_headers');
                }

                return;
            }
            if (++$counts['considered'] > 5000) {
                throw new ImportFileException('row_count_limit');
            }
            if (count($cells) > count($headers)) {
                $normalized = ['values' => [], 'key' => null, 'reasons' => ['row' => 'invalid_columns']];
            } else {
                $normalized = $normalizer->normalize(array_combine($headers, array_pad($cells, count($headers), null)));
            }
            $classification = 'error';
            if ($normalized['reasons'] === []) {
                $key = $normalized['key'];
                $field = $entity === 'customers' ? 'phone' : 'name';
                if (isset($existing[$key])) {
                    $classification = 'duplicate';
                    $normalized['reasons'] = [$field => 'already_exists'];
                } elseif (isset($seen[$key])) {
                    $classification = 'duplicate';
                    $normalized['reasons'] = [$field => 'duplicate_in_file'];
                } else {
                    $classification = 'create';
                    $seen[$key] = true;
                }
            }
            $counts[$classification]++;
            $rows[] = ['line_number' => $number, 'classification' => $classification] + $normalized;
        };
        $sheet = null;
        if ($format === 'xlsx') {
            $sheet = $this->xlsx->readFirstSheet($path, $consume, $receivedAt);
        } else {
            $content = file_get_contents($path);
            if (! mb_check_encoding($content, 'UTF-8')) {
                throw new ImportFileException('invalid_utf8');
            }
            $stream = fopen($path, 'rb');
            try {
                $first = fgets($stream);
                if ($first === false) {
                    throw new ImportFileException('invalid_headers');
                }
                $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
                $delimiter = count(str_getcsv($first, ';', '"', '')) > count(str_getcsv($first, ',', '"', '')) ? ';' : ',';
                rewind($stream);
                if (str_starts_with($content, "\xEF\xBB\xBF")) {
                    fseek($stream, 3);
                }
                $number = 1;
                while (! feof($stream)) {
                    $start = ftell($stream);
                    $cells = fgetcsv($stream, null, $delimiter, '"', '');
                    if ($cells === false) {
                        break;
                    }
                    $consume($cells, $number);
                    $number += max(1, substr_count(substr($content, $start, ftell($stream) - $start), "\n"));
                }
            } finally {
                fclose($stream);
            }
        }
        if ($headers === null) {
            throw new ImportFileException('invalid_headers');
        }

        return ['sheet_name' => $sheet, 'rows' => $rows, 'counts' => $counts, 'can_confirm' => $counts['error'] === 0 && $counts['create'] > 0];
    }
}
