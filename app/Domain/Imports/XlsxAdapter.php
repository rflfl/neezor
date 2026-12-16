<?php

namespace App\Domain\Imports;

use Illuminate\Filesystem\Filesystem;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;

final class XlsxAdapter
{
    public function __construct(private ?string $temporaryRoot = null) {}

    /** The callback receives literal cell values and the physical row number. */
    public function readFirstSheet(string $path, callable $consume, ?int $receivedAt = null): string
    {
        (new XlsxExpansionGuard)->validate($path);

        $root = $this->temporaryRoot ?? storage_path('app/private/imports/reader');
        $temporary = $root.'/'.($receivedAt ?? now()->getTimestamp()).'-'.bin2hex(random_bytes(16));
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new RuntimeException('xlsx_storage_unavailable');
        }
        chmod($root, 0700);
        if (! mkdir($temporary, 0700)) {
            throw new RuntimeException('xlsx_storage_unavailable');
        }

        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $options->setTempFolder($temporary);
        $reader = new Reader($options);

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    // FormulaCell::getValue is the expression, never the cached result.
                    $values = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
                    $consume($values, $number);
                }

                return $sheet->getName();
            }

            throw new RuntimeException('xlsx_no_sheet');
        } finally {
            try {
                $reader->close();
            } finally {
                (new Filesystem)->deleteDirectory($temporary);
            }
        }
    }
}
