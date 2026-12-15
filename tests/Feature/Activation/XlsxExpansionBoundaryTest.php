<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ImportFileException;
use App\Domain\Imports\XlsxAdapter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class XlsxExpansionBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $directory, int $excess): string
    {
        $path = $directory.'/boundary.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['name', 'phone']));
        $writer->close();
        $zip = new ZipArchive;
        $zip->open($path);
        $size = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $size += $zip->statIndex($index)['size'];
        }
        $source = $directory.'/padding';
        $stream = fopen($source, 'wb');
        $remaining = 64 * 1024 * 1024 - $size + $excess;
        while ($remaining > 0) {
            $remaining -= fwrite($stream, str_repeat('x', min(1024 * 1024, $remaining)));
        }
        fclose($stream);
        $zip->addFile($source, 'padding.txt');
        $zip->close();

        return $path;
    }

    public function test_valid_xlsx_at_exact_limit_is_still_readable(): void
    {
        $directory = sys_get_temp_dir().'/activation-boundary-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            $path = $this->fixture($directory, 0);
            $rows = [];
            $name = (new XlsxAdapter($directory.'/private'))->readFirstSheet($path, function ($values, $number) use (&$rows): void {
                $rows[$number] = $values;
            });
            $this->assertSame('Sheet1', $name);
            $this->assertSame([1 => ['name', 'phone']], $rows);
            $this->assertSame([], glob($directory.'/private/*'));
            $this->assertDatabaseCount('customers', 0);
            $this->assertDatabaseCount('services', 0);
        } finally {
            (new Filesystem)->deleteDirectory($directory);
        }
    }

    public function test_excess_is_rejected_before_reader_or_private_workspace_opens(): void
    {
        $directory = sys_get_temp_dir().'/activation-boundary-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            $path = $this->fixture($directory, 1);
            // Deliberately invalid workbook: expansion must win before the parser.
            $zip = new ZipArchive;
            $zip->open($path);
            $zip->addFromString('xl/workbook.xml', 'invalid xml');
            $zip->addFromString('extra', str_repeat('x', 4096));
            $zip->close();
            try {
                (new XlsxAdapter($directory.'/private'))->readFirstSheet($path, fn () => $this->fail('No row may be read'));
                $this->fail('Excess must be rejected');
            } catch (ImportFileException $exception) {
                $this->assertSame(422, $exception->getStatusCode());
                $this->assertSame('xlsx_expansion_limit', $exception->errorCode);
            }
            $this->assertDirectoryDoesNotExist($directory.'/private');
            $this->assertDatabaseCount('customers', 0);
            $this->assertDatabaseCount('services', 0);
        } finally {
            (new Filesystem)->deleteDirectory($directory);
        }
    }
}
