<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ImportFileException;
use App\Domain\Imports\ImportReviewParser;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportReviewParserTest extends TestCase
{
    use RefreshDatabase;

    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'review');
        file_put_contents($path, $content);
        $this->paths[] = $path;

        return $path;
    }

    private function parse(string $content, string $entity = 'customers'): array
    {
        return (new ImportReviewParser)->parse($this->file($content), 'csv', $entity, $this->organization->id);
    }

    public static function variants(): array
    {
        return [[',', ''], [';', ''], [',', "\xEF\xBB\xBF"], [';', "\xEF\xBB\xBF"]];
    }

    #[DataProvider('variants')]
    public function test_csv_variants_and_classification_without_writes(string $delimiter, string $bom): void
    {
        $existing = Customer::factory()->create(['phone' => '+55 (11) 99999-8888', 'active' => false]);
        $existing->delete();
        $before = $existing->refresh()->getRawOriginal();
        $csv = "name,phone,email,birth_date,notes\nNovo,11988887777,,,=1+1\nLegado,11999998888,,,\n,11977776666,,,\n";
        $result = $this->parse($bom.str_replace(',', $delimiter, $csv));
        $this->assertSame(['considered' => 3, 'create' => 1, 'duplicate' => 1, 'error' => 1], $result['counts']);
        $this->assertFalse($result['can_confirm']);
        $this->assertNull($result['sheet_name']);
        $this->assertSame([2, 3, 4], array_column($result['rows'], 'line_number'));
        $this->assertSame(['create', 'duplicate', 'error'], array_column($result['rows'], 'classification'));
        $this->assertSame(['phone' => 'already_exists'], $result['rows'][1]['reasons']);
        $this->assertSame(['name' => 'invalid_name'], $result['rows'][2]['reasons']);
        $this->assertSame('=1+1', $result['rows'][0]['values']['notes']);
        $this->assertSame($before, $existing->fresh()->getRawOriginal());
        $this->assertSame(1, Customer::withTrashed()->count());
        $this->assertDatabaseCount('services', 0);
    }

    public function test_first_valid_occurrence_wins_and_blank_lines_keep_physical_numbers(): void
    {
        $result = $this->parse("name,phone,email,birth_date,notes\n\n,11988887777,,,\nFirst,11988887777,,,\nAgain,+55 (11) 98888-7777,,,\n,,,,\n");
        $this->assertSame(['considered' => 3, 'create' => 1, 'duplicate' => 1, 'error' => 1], $result['counts']);
        $this->assertSame([3, 4, 5], array_column($result['rows'], 'line_number'));
        $this->assertSame(['error', 'create', 'duplicate'], array_column($result['rows'], 'classification'));
        $this->assertSame(['phone' => 'duplicate_in_file'], $result['rows'][2]['reasons']);
    }

    public function test_service_keys_include_trashed_and_preserve_accents_and_other_tenant(): void
    {
        $service = Service::factory()->create(['name' => ' Corte  Feminino ', 'active' => false]);
        $service->delete();
        $before = $service->refresh()->getRawOriginal();
        $other = Organization::factory()->create();
        Service::factory()->create(['organization_id' => $other->id, 'name' => 'Novo']);
        $result = $this->parse("name,duration,price,professional_percentage,salon_percentage\nCORTE FEMININO,30,40,50,50\nPÉ,30,40,50,50\npe,30,40,50,50\nNovo,30,40,50,50\npé,30,40,50,50\n", 'services');
        $this->assertSame(['considered' => 5, 'create' => 3, 'duplicate' => 2, 'error' => 0], $result['counts']);
        $this->assertTrue($result['can_confirm']);
        $this->assertSame(['duplicate', 'create', 'create', 'create', 'duplicate'], array_column($result['rows'], 'classification'));
        $this->assertSame($before, $service->fresh()->getRawOriginal());
        $this->assertSame(1, Service::withTrashed()->count());
    }

    public function test_customer_from_other_tenant_does_not_collide(): void
    {
        Customer::factory()->create(['organization_id' => Organization::factory()->create()->id, 'phone' => '11988887777']);
        $result = $this->parse("name,phone,email,birth_date,notes\nNovo,11988887777,,,\n");
        $this->assertSame(['considered' => 1, 'create' => 1, 'duplicate' => 0, 'error' => 0], $result['counts']);
        $this->assertTrue($result['can_confirm']);
    }

    public function test_zero_candidates_blocks_confirmation(): void
    {
        $result = $this->parse("name,phone,email,birth_date,notes\n\n,,,,\n");
        $this->assertSame(['considered' => 0, 'create' => 0, 'duplicate' => 0, 'error' => 0], $result['counts']);
        $this->assertFalse($result['can_confirm']);
    }

    public function test_csv_multiline_text_preserves_physical_line_and_literal_value(): void
    {
        $result = $this->parse("name,phone,email,birth_date,notes\nFirst,11988887777,,,\"a\nb\"\nSecond,11977776666,,,\n");
        $this->assertSame([2, 4], array_column($result['rows'], 'line_number'));
        $this->assertSame("a\nb", $result['rows'][0]['values']['notes']);
    }

    public static function invalidFiles(): array
    {
        return [["\xFF", 'csv', 'customers', 'invalid_utf8'], ['name,phone', 'csv', 'customers', 'invalid_headers'], ['', 'csv', 'customers', 'invalid_headers'], ['', 'xls', 'customers', 'invalid_format'], ['', 'csv', 'appointments', 'invalid_format']];
    }

    #[DataProvider('invalidFiles')]
    public function test_invalid_file_rejected_without_catalog_writes(string $content, string $format, string $entity, string $code): void
    {
        try {
            (new ImportReviewParser)->parse($this->file($content), $format, $entity, $this->organization->id);
            $this->fail('Expected rejection');
        } catch (ImportFileException $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertSame($code, $error->errorCode);
        }
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('services', 0);
    }

    public function test_exact_five_mib_accepted_and_one_byte_over_rejected(): void
    {
        $prefix = "name,phone,email,birth_date,notes\nClient,11988887777,,,";
        $content = $prefix.str_repeat('a', 5 * 1024 * 1024 - strlen($prefix));
        $result = $this->parse($content);
        $this->assertTrue($result['can_confirm']);
        $this->assertSame(5 * 1024 * 1024 - strlen($prefix), strlen($result['rows'][0]['values']['notes']));
        try {
            $this->parse($content.'a');
            $this->fail('Expected rejection');
        } catch (ImportFileException $error) {
            $this->assertSame('file_size_limit', $error->errorCode);
        }
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_exact_five_thousand_rows_and_one_over(): void
    {
        $content = "name,phone,email,birth_date,notes\n";
        for ($i = 0; $i < 5000; $i++) {
            $content .= 'Client,'.(11900000000 + $i).",,,\n";
        }
        $result = $this->parse($content);
        $this->assertSame(['considered' => 5000, 'create' => 5000, 'duplicate' => 0, 'error' => 0], $result['counts']);
        $this->assertCount(5000, $result['rows']);
        $this->assertSame(5001, $result['rows'][4999]['line_number']);
        try {
            $this->parse($content."Next,11999998888,,,\n");
            $this->fail('Expected rejection');
        } catch (ImportFileException $error) {
            $this->assertSame('row_count_limit', $error->errorCode);
        }
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_xlsx_first_sheet_name_blanks_native_date_and_formula(): void
    {
        $path = $this->file('');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Clientes reais');
        $writer->addRow(Row::fromValues(['name', 'phone', 'email', 'birth_date', 'notes']));
        $writer->addRow(Row::fromValues(['', '', '', '', '']));
        $writer->addRow(Row::fromValues(['=1+1', '11988887777', '', new \DateTimeImmutable('2000-02-29'), 'literal'], (new Style)->setFormat('yyyy-mm-dd')));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->addRow(Row::fromValues(['invalid']));
        $writer->close();
        $result = (new ImportReviewParser)->parse($path, 'xlsx', 'customers', $this->organization->id);
        $this->assertSame('Clientes reais', $result['sheet_name']);
        $this->assertSame([3], array_column($result['rows'], 'line_number'));
        $this->assertSame('=1+1', $result['rows'][0]['values']['name']);
        $this->assertSame('2000-02-29', $result['rows'][0]['values']['birth_date']);
        $this->assertTrue($result['can_confirm']);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_xlsx_exact_five_thousand_rows_and_one_over(): void
    {
        foreach ([5000, 5001] as $count) {
            $path = $this->file('');
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues(['name', 'phone', 'email', 'birth_date', 'notes']));
            for ($i = 0; $i < $count; $i++) {
                $writer->addRow(Row::fromValues(['Client', (string) (11900000000 + $i), '', '', '']));
            }
            $writer->close();
            try {
                $result = (new ImportReviewParser)->parse($path, 'xlsx', 'customers', $this->organization->id);
                $this->assertSame(5000, $count);
                $this->assertSame(['considered' => 5000, 'create' => 5000, 'duplicate' => 0, 'error' => 0], $result['counts']);
                $this->assertCount(5000, $result['rows']);
                $this->assertSame(5001, $result['rows'][4999]['line_number']);
            } catch (ImportFileException $exception) {
                $this->assertSame(5001, $count);
                $this->assertSame('row_count_limit', $exception->errorCode);
            }
        }
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_xlsx_exact_five_mib_and_one_byte_over(): void
    {
        $path = $this->file('');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['name', 'phone', 'email', 'birth_date', 'notes']));
        $writer->addRow(Row::fromValues(['Client', '11988887777', '', '', '']));
        $writer->close();
        $size = 5 * 1024 * 1024;
        $padding = $size - filesize($path) - 112;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $zip = new \ZipArchive;
            $zip->open($path);
            $zip->addFromString('padding', str_repeat('p', $padding));
            $zip->setCompressionName('padding', \ZipArchive::CM_STORE);
            $zip->close();
            clearstatcache(true, $path);
            $padding += $size - filesize($path);
        }
        $this->assertSame($size, filesize($path));
        $result = (new ImportReviewParser)->parse($path, 'xlsx', 'customers', $this->organization->id);
        $this->assertSame(['considered' => 1, 'create' => 1, 'duplicate' => 0, 'error' => 0], $result['counts']);
        file_put_contents($path, 'x', FILE_APPEND);
        clearstatcache(true, $path);
        try {
            (new ImportReviewParser)->parse($path, 'xlsx', 'customers', $this->organization->id);
            $this->fail('Expected rejection');
        } catch (ImportFileException $exception) {
            $this->assertSame('file_size_limit', $exception->errorCode);
        }
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_legacy_keys_are_read_across_batches(): void
    {
        Customer::factory()->count(500)->create(['phone' => '1133334444']);
        Customer::factory()->create(['phone' => '+55 (11) 98888-7777', 'active' => false]);
        $result = $this->parse("name,phone,email,birth_date,notes\nClient,11988887777,,,\n");
        $this->assertSame(['considered' => 1, 'create' => 0, 'duplicate' => 1, 'error' => 0], $result['counts']);
        $this->assertFalse($result['can_confirm']);
        $this->assertDatabaseCount('customers', 501);
    }

    public function test_missing_optional_trailing_cells_are_absent_values(): void
    {
        $result = $this->parse("name,phone,email,birth_date,notes\nClient,11988887777\n");
        $this->assertSame([], $result['rows'][0]['reasons']);
        $this->assertSame(['name' => 'Client', 'phone' => '11988887777', 'email' => null, 'birth_date' => null, 'notes' => null], $result['rows'][0]['values']);
        $this->assertSame('create', $result['rows'][0]['classification']);
        $this->assertTrue($result['can_confirm']);
    }
}
