<?php

namespace Tests\Feature;

use App\Exports\CalonPelangganTemplateExport;
use App\Exports\ComprehensiveReportExport;
use App\Exports\GasInExport;
use App\Exports\JalurJointTemplateExport;
use App\Exports\JalurLoweringTemplateExport;
use App\Exports\JalurMc0TemplateExport;
use App\Exports\PilotComparisonExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Guards the Laravel Excel 4 / PhpSpreadsheet 5 upgrade: every export must build a
 * readable .xlsx file whose first row is its headings.
 */
class ExcelExportSmokeTest extends TestCase
{
    use RefreshDatabase;

    public static function exports(): array
    {
        return [
            'calon pelanggan template' => [fn () => new CalonPelangganTemplateExport()],
            'jalur joint template'     => [fn () => new JalurJointTemplateExport()],
            'jalur lowering template'  => [fn () => new JalurLoweringTemplateExport()],
            'jalur mc0 template'       => [fn () => new JalurMc0TemplateExport()],
            'gas in export'            => [fn () => new GasInExport()],
            'comprehensive report'     => [fn () => new ComprehensiveReportExport()],
            'pilot comparison'         => [fn () => new PilotComparisonExport([])],
        ];
    }

    #[DataProvider('exports')]
    public function test_export_builds_a_readable_xlsx(\Closure $make): void
    {
        $export = $make();

        $binary = Excel::raw($export, ExcelFormat::XLSX);
        $this->assertNotEmpty($binary);

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $binary);

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $firstRow = $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1')[0];

            if (method_exists($export, 'headings')) {
                $headings = $export->headings();
                // Some exports put a multi-row heading block; the first row must match its first entry.
                $expected = is_array($headings[0] ?? null) ? $headings[0] : $headings;
                $this->assertSame(
                    array_map('strval', array_values($expected)),
                    array_map('strval', array_slice($firstRow, 0, count($expected)))
                );
            }
        } finally {
            @unlink($path);
        }
    }

    public function test_customer_template_round_trips_through_the_import(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        file_put_contents($path, Excel::raw(new CalonPelangganTemplateExport(), ExcelFormat::XLSX));

        try {
            $import = new \App\Imports\CalonPelangganImport(dryRun: true);
            Excel::import($import, $path);

            $results = $import->getResults();
            $this->assertIsArray($results);
            $this->assertNotEmpty($results);
            $this->assertDatabaseCount('calon_pelanggan', 0);
        } finally {
            @unlink($path);
        }
    }
}
