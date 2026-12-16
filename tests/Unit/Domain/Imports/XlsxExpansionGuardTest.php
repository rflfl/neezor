<?php

namespace Tests\Unit\Domain\Imports;

use App\Domain\Imports\ImportFileException;
use App\Domain\Imports\XlsxExpansionGuard;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxExpansionGuardTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/activation-expansion-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function fixture(array $sizes): string
    {
        $zip = new ZipArchive;
        $path = $this->directory.'/fixture.xlsx';
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($sizes as $index => $size) {
            $source = $this->directory.'/source-'.$index;
            $stream = fopen($source, 'wb');
            for ($remaining = $size; $remaining > 0; $remaining -= $written) {
                $written = fwrite($stream, str_repeat('x', min(1024 * 1024, $remaining)));
            }
            fclose($stream);
            $zip->addFile($source, 'entry-'.$index);
        }
        $zip->close();

        return $path;
    }

    private function assertRejected(string $path): void
    {
        try {
            (new XlsxExpansionGuard)->validate($path);
            $this->fail('An expanded archive exceeding 64 MiB must be rejected');
        } catch (ImportFileException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame('xlsx_expansion_limit', $exception->errorCode);
        }
    }

    public function test_exactly_64_mib_is_accepted(): void
    {
        $path = $this->fixture([64 * 1024 * 1024]);
        (new XlsxExpansionGuard)->validate($path);
        $this->assertFileExists($path);
        $this->assertSame(['fixture.xlsx', 'source-0'], array_values(array_diff(scandir($this->directory), ['.', '..'])));
    }

    public function test_one_byte_above_limit_is_rejected(): void
    {
        $this->assertRejected($this->fixture([64 * 1024 * 1024 + 1]));
    }

    public function test_sizes_are_summed_across_all_entries(): void
    {
        $this->assertRejected($this->fixture([32 * 1024 * 1024, 32 * 1024 * 1024 + 1]));
    }

    public static function forgedSizes(): array
    {
        return [[[64 * 1024 * 1024 + 1]], [[32 * 1024 * 1024, 32 * 1024 * 1024 + 1]]];
    }

    #[DataProvider('forgedSizes')]
    public function test_real_bytes_cannot_bypass_limit_with_forged_declared_size(array $sizes): void
    {
        $path = $this->fixture($sizes);
        $bytes = file_get_contents($path);
        $offset = 0;
        while (($central = strpos($bytes, "PK\x01\x02", $offset)) !== false) {
            $local = unpack('V', substr($bytes, $central + 42, 4))[1];
            $bytes = substr_replace($bytes, pack('V', 1), $central + 24, 4);
            $bytes = substr_replace($bytes, pack('V', 1), $local + 22, 4);
            $offset = $central + 46;
        }
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertSame(1, $zip->statIndex(0)['size']);
        $zip->close();
        $this->assertRejected($path);
    }

    public function test_entry_names_are_never_extracted_to_filesystem(): void
    {
        $path = $this->directory.'/paths.xlsx';
        $escape = $this->directory.'-escape';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('../'.basename($escape), 'outside');
        $zip->addFromString($escape, 'absolute');
        $zip->close();
        (new XlsxExpansionGuard)->validate($path);
        $this->assertFileDoesNotExist($escape);
        $this->assertSame(['paths.xlsx'], array_values(array_diff(scandir($this->directory), ['.', '..'])));
    }
}
