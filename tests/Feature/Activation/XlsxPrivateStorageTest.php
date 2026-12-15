<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\XlsxAdapter;
use Illuminate\Filesystem\Filesystem;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class XlsxPrivateStorageTest extends TestCase
{
    public function test_default_reader_workspace_is_private_and_removed_after_read(): void
    {
        $directory = sys_get_temp_dir().'/activation-private-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $this->app->useStoragePath($directory);
        try {
            $path = $directory.'/fixture.xlsx';
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues(['literal text']));
            $writer->close();
            $rows = [];
            (new XlsxAdapter)->readFirstSheet($path, function ($values, $number) use (&$rows, $directory): void {
                $workspaces = glob($directory.'/app/private/imports/reader/*');
                $this->assertCount(1, $workspaces);
                $this->assertSame(0700, fileperms($workspaces[0]) & 0777);
                $rows[$number] = $values;
            });
            $this->assertSame([1 => ['literal text']], $rows);
            $this->assertSame([], glob($directory.'/app/private/imports/reader/*'));
        } finally {
            (new Filesystem)->deleteDirectory($directory);
        }
    }
}
