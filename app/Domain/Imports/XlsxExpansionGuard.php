<?php

namespace App\Domain\Imports;

use ZipArchive;

final class XlsxExpansionGuard
{
    public const MAX_EXPANDED_BYTES = 64 * 1024 * 1024;

    public function validate(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new ImportFileException('invalid_xlsx');
        }

        try {
            $declared = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if ($entry === false) {
                    throw new ImportFileException('invalid_xlsx');
                }
                $declared += $entry['size'];
                $this->assertWithinLimit($declared);
            }

            $actual = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $stream = $archive->getStreamIndex($index);
                if ($stream === false) {
                    throw new ImportFileException('invalid_xlsx');
                }
                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, min(8192, self::MAX_EXPANDED_BYTES - $actual + 1));
                        if ($chunk === false) {
                            throw new ImportFileException('invalid_xlsx');
                        }
                        $actual += strlen($chunk);
                        $this->assertWithinLimit($actual);
                    }
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function assertWithinLimit(int $bytes): void
    {
        if ($bytes > self::MAX_EXPANDED_BYTES) {
            throw new ImportFileException('xlsx_expansion_limit');
        }
    }
}
