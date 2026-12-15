<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ImportTemplate;
use App\Domain\Imports\XlsxAdapter;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportTemplateTest extends TestCase
{
    use RefreshDatabase;

    public static function templates(): array
    {
        return [['customers', 'csv'], ['services', 'csv'], ['customers', 'xlsx'], ['services', 'xlsx']];
    }

    #[DataProvider('templates')]
    public function test_download_contains_only_safe_headers_and_instructions(string $entity, string $format): void
    {
        Customer::factory()->create(['name' => '=PRIVATE()', 'phone' => '11999998888']);
        $response = $this->actingAs(User::factory()->create())->get('/api/imports/templates/'.$entity.'/'.$format);
        $response->assertOk()->assertDownload('neezor-'.$entity.'.'.$format)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(ImportTemplate::INSTRUCTIONS[$entity], rawurldecode($response->headers->get('X-Import-Instructions')));
        $headers = $entity === 'customers' ? ['name', 'phone', 'email', 'birth_date', 'notes'] : ['name', 'duration', 'price', 'professional_percentage', 'salon_percentage'];
        $content = $response->streamedContent();
        if ($format === 'csv') {
            $this->assertSame($headers, str_getcsv(substr(trim($content), 3), ',', '"', ''));
            $this->assertStringNotContainsString('PRIVATE', $content);
        } else {
            $path = tempnam(sys_get_temp_dir(), 'template');
            file_put_contents($path, $content);
            try {
                $rows = [];
                $sheet = (new XlsxAdapter)->readFirstSheet($path, function ($values, $line) use (&$rows) {
                    $rows[$line] = $values;
                });
                $this->assertSame($entity, $sheet);
                $this->assertSame([1 => $headers], $rows);
                $zip = new \ZipArchive;
                $zip->open($path);
                $this->assertStringNotContainsString('<f', $zip->getFromName('xl/worksheets/sheet1.xml'));
                $zip->close();
            } finally {
                unlink($path);
            }
        }
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('services', 0);
    }

    public function test_anonymous_is_unauthorized(): void
    {
        $this->getJson('/api/imports/templates/customers/csv')->assertUnauthorized();
    }

    public function test_attendant_is_forbidden(): void
    {
        $user = User::factory()->create();
        $user->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);
        $this->actingAs($user)->getJson('/api/imports/templates/customers/csv')->assertForbidden();
    }

    #[DataProvider('invalidRoutes')]
    public function test_unknown_contract_is_not_found(string $suffix): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/imports/templates/'.$suffix)->assertNotFound();
    }

    public static function invalidRoutes(): array
    {
        return [['appointments/csv'], ['customers/xls']];
    }
}
