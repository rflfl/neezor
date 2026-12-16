<?php

namespace Tests\Unit\Domain\Imports;

use App\Domain\Imports\ImportFileException;
use App\Domain\Imports\ImportReviewParser;
use PHPUnit\Framework\TestCase;

class ImportReviewEnvelopeTest extends TestCase
{
    public function test_unknown_format_rejected_before_catalog_or_reader(): void
    {
        try {
            (new ImportReviewParser)->parse('/does-not-exist', 'xls', 'customers', 1);
            $this->fail('Expected rejection');
        } catch (ImportFileException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame('invalid_format', $exception->errorCode);
        }
    }

    public function test_one_byte_over_five_mib_rejected_before_catalog_or_reader(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'envelope');
        $stream = fopen($path, 'wb');
        ftruncate($stream, 5 * 1024 * 1024 + 1);
        fclose($stream);
        try {
            (new ImportReviewParser)->parse($path, 'xlsx', 'customers', 1);
            $this->fail('Expected rejection');
        } catch (ImportFileException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame('file_size_limit', $exception->errorCode);
        } finally {
            unlink($path);
        }
    }
}
