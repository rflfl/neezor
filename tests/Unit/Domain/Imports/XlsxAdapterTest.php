<?php

namespace Tests\Unit\Domain\Imports;

use App\Domain\Imports\XlsxAdapter;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Filesystem\Filesystem;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class XlsxAdapterTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/activation-xlsx-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function fixture(array $rows, bool $secondSheet = false): string
    {
        $path = $this->directory.'/fixture.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        try {
            $writer->getCurrentSheet()->setName('Customers');
            foreach ($rows as $row) {
                $writer->addRow($row instanceof Row ? $row : Row::fromValues($row));
            }
            if ($secondSheet) {
                $writer->addNewSheetAndMakeItCurrent()->setName('Ignored');
                $writer->addRow(Row::fromValues(['must not read']));
            }
        } finally {
            $writer->close();
        }

        return $path;
    }

    private function read(string $path): array
    {
        $rows = [];
        $name = (new XlsxAdapter($this->directory.'/private'))->readFirstSheet($path, function ($values, $number) use (&$rows): void {
            $rows[$number] = $values;
        });

        return [$name, $rows];
    }

    public function test_reads_only_first_named_sheet(): void
    {
        [$name, $rows] = $this->read($this->fixture([['name', 'phone'], ['Example', '11999998888']], true));
        $this->assertSame('Customers', $name);
        $this->assertSame([1 => ['name', 'phone'], 2 => ['Example', '11999998888']], $rows);
    }

    public function test_preserves_empty_rows_and_physical_numbers(): void
    {
        [, $rows] = $this->read($this->fixture([['name'], [''], ['Third']]));
        $this->assertSame([1, 2, 3], array_keys($rows));
        $this->assertSame('', implode('', $rows[2]));
        $this->assertSame(['Third'], $rows[3]);
    }

    public function test_formula_is_literal_even_with_cached_result(): void
    {
        [, $rows] = $this->read($this->fixture([new Row([new FormulaCell('=1+1', null, 2)])]));
        $this->assertSame('=1+1', $rows[1][0]);
    }

    public function test_excel_date_is_not_an_arbitrary_serial_number(): void
    {
        [, $rows] = $this->read($this->fixture([Row::fromValues([new DateTimeImmutable('2000-02-29')], (new Style)->setFormat('yyyy-mm-dd'))]));
        $this->assertInstanceOf(DateTimeInterface::class, $rows[1][0]);
        $this->assertSame('2000-02-29', $rows[1][0]->format('Y-m-d'));
    }

    public function test_callback_failure_closes_and_removes_private_temporary_files(): void
    {
        $path = $this->fixture([['Example']]);
        $failure = new RuntimeException('consumer failed');
        try {
            (new XlsxAdapter($this->directory.'/private'))->readFirstSheet($path, function () use ($failure): void {
                $directories = glob($this->directory.'/private/*');
                $this->assertCount(1, $directories);
                $this->assertSame(0700, fileperms($directories[0]) & 0777);
                throw $failure;
            });
            $this->fail('Callback failure must propagate');
        } catch (RuntimeException $exception) {
            $this->assertSame($failure, $exception);
        }
        $this->assertSame([], glob($this->directory.'/private/*'));
    }

    public function test_open_failure_removes_private_temporary_files(): void
    {
        $path = $this->directory.'/invalid.xlsx';
        file_put_contents($path, 'invalid zip');
        $exception = null;
        try {
            $this->read($path);
        } catch (Throwable $failure) {
            $exception = $failure;
        }
        $this->assertNotNull($exception);
        $this->assertSame([], glob($this->directory.'/private/*'));
    }
}
