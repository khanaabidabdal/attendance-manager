<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Services\TemporaryFileService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;
use Tests\TestCase;

class DashboardAndExportTest extends TestCase
{
    public function test_dashboard_loads_locally(): void
    {
        $this->get('/')->assertOk()->assertSee('Attendance XML Manager');
    }

    public function test_xml_upload_is_processed(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/valid.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$file]])
            ->assertRedirect('/');

        $this->get('/')->assertSee('Factory1.xml')->assertSee('Attendance records');
    }

    public function test_preview_paginates_without_dropping_rows(): void
    {
        $rows = '';
        for ($i = 1; $i <= 55; $i++) {
            $rows .= '<ROW Pin="0001" sTime="07:00" MachineName="Factory1" checktype="I" sensorid="1" sDate="25/08/2025"/>';
        }
        $xml = '<DATAPACKET Version="2.0"><METADATA><FIELDS/></METADATA><ROWDATA>'.$rows.'</ROWDATA></DATAPACKET>';
        $file = UploadedFile::fake()->createWithContent('many.xml', $xml);
        $this->post('/upload', ['xml_files' => [$file]])->assertRedirect('/');
        $this->post('/preview', ['mode' => 'all'])->assertRedirect('/');

        $firstPage = $this->get('/')->assertSee('55 matches')->assertSee('Page 1 of 2');
        $this->assertSame(50, substr_count($firstPage->getContent(), '<td>0001</td>'));
        $secondPage = $this->get('/?page=2')->assertSee('Page 2 of 2');
        $this->assertSame(5, substr_count($secondPage->getContent(), '<td>0001</td>'));
    }

    public function test_pin_machine_and_date_filters_are_applied_to_preview(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/pin-filter.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$file]])->assertRedirect('/');

        $this->post('/preview', [
            'mode' => 'range',
            'start' => '2025-08-25',
            'end' => '2025-08-25',
            'pins' => '3936,003936',
            'machines' => ['Factory1'],
        ])->assertRedirect('/');

        $this->get('/')->assertSee('1 matches')->assertSee('<td>3936</td>', false)
            ->assertDontSee('<td>13936</td>', false)
            ->assertDontSee('<td>39360</td>', false)
            ->assertDontSee('<td>003936</td>', false);
    }

    public function test_filtered_xml_download_contains_only_exact_pin_rows(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/pin-filter.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$file]])->assertRedirect('/');
        $this->post('/preview', [
            'mode' => 'single',
            'date' => '2025-08-25',
            'pins' => '3936',
            'machines' => ['Factory1'],
        ])->assertRedirect('/');

        $response = $this->followingRedirects()->post('/export/xml', [
            'mode' => 'single',
            'date' => '2025-08-25',
            'pins' => '3936',
            'machines' => ['Factory1'],
        ]);
        $response->assertOk()->assertSee('Export ready.');
        preg_match('/href="([^"]*\/download\/[a-f0-9-]+)"/', $response->getContent(), $download);
        $this->assertNotEmpty($download[1] ?? null);

        $fileResponse = $this->get($download[1]);
        $fileResponse->assertOk();
        $xml = file_get_contents($fileResponse->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('Pin="3936"', $xml);
        $this->assertStringNotContainsString('Pin="13936"', $xml);
        $this->assertStringNotContainsString('Pin="39360"', $xml);
        $this->withSession(['attendance_batch' => 'f39e45cf-7890-4788-a8d2-8b5a2a3c7c34'])
            ->get($download[1])->assertNotFound();
    }

    public function test_identical_source_filenames_are_stored_as_distinct_uploads(): void
    {
        $first = new UploadedFile(base_path('tests/Fixtures/valid.xml'), 'Factory1.xml', 'text/xml', null, true);
        $second = new UploadedFile(base_path('tests/Fixtures/pin-filter.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$first, $second]])->assertRedirect('/');
        $this->get('/')->assertSee('Factory1.xml (1)')->assertSee('Factory1.xml (2)');
    }

    public function test_combined_excel_and_daily_zip_match_filtered_rows(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/pin-filter.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$file]])->assertRedirect('/');
        $filters = [
            'mode' => 'range',
            'start' => '2025-08-25',
            'end' => '2025-08-27',
            'pins' => '3936',
            'machines' => ['Factory1'],
        ];
        $this->post('/preview', $filters)->assertRedirect('/');

        $excelPage = $this->followingRedirects()->post('/export/excel', $filters + ['combined' => '1']);
        $excelLink = $this->downloadLink($excelPage->getContent());
        $excelResponse = $this->get($excelLink)->assertOk();
        $excelPath = $excelResponse->baseResponse->getFile()->getPathname();
        $workbook = IOFactory::load($excelPath);
        $sheet = $workbook->getActiveSheet();
        $this->assertSame(3, $sheet->getHighestRow());
        $this->assertSame('SourceFile', $sheet->getCell('G1')->getValue());
        $this->assertSame('Factory1.xml', $sheet->getCell('G2')->getValue());
        $this->assertSame('3936', $sheet->getCell('A2')->getValue());
        $workbook->disconnectWorksheets();

        $zipPage = $this->followingRedirects()->post('/export/zip', $filters + ['bundle' => 'both', 'generate_empty' => '1']);
        $zipPage->assertOk()->assertSee('Export ready.');
        $zipLink = $this->downloadLink($zipPage->getContent());
        $zipResponse = $this->get($zipLink)->assertOk();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipResponse->baseResponse->getFile()->getPathname()));
        foreach (['2025-08-25', '2025-08-26', '2025-08-27'] as $date) {
            $xmlName = $date.'/XML/Factory1_'.$date.'.xml';
            $excelName = $date.'/Excel/Factory1_'.$date.'.xlsx';
            $xml = $zip->getFromName($xmlName);
            $this->assertNotFalse($xml);
            $expectedRows = $date === '2025-08-27' ? 0 : 1;
            $this->assertSame($expectedRows, substr_count($xml, '<ROW '));
            $xlsxBytes = $zip->getFromName($excelName);
            $this->assertNotFalse($xlsxBytes);
            $temporary = tempnam(sys_get_temp_dir(), 'daily-xlsx');
            file_put_contents($temporary, $xlsxBytes);
            $dailyBook = IOFactory::load($temporary);
            $this->assertSame($expectedRows + 1, $dailyBook->getActiveSheet()->getHighestRow());
            $dailyBook->disconnectWorksheets();
            unlink($temporary);
        }
        $this->assertStringNotContainsString('3936', $zip->getFromName('export-summary.txt'));
        $zip->close();
    }

    public function test_xml_export_can_split_selected_pins(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/pin-filter.xml'), 'Factory1.xml', 'text/xml', null, true);
        $this->post('/upload', ['xml_files' => [$file]])->assertRedirect('/');
        $filters = [
            'mode' => 'range',
            'start' => '2025-08-25',
            'end' => '2025-08-26',
            'pins' => '3936,003936',
            'machines' => ['Factory1'],
            'split_pins' => '1',
        ];
        $response = $this->followingRedirects()->post('/export/xml', $filters);
        $link = $this->downloadLink($response->getContent());
        $download = $this->get($link)->assertOk();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($download->baseResponse->getFile()->getPathname()));
        $this->assertSame(2, substr_count($zip->getFromName('Factory1_PIN-3936_2025-08-25_to_2025-08-26.xml'), '<ROW '));
        $this->assertSame(0, substr_count($zip->getFromName('Factory1_PIN-003936_2025-08-25_to_2025-08-26.xml'), '<ROW '));
        $zip->close();
    }

    public function test_expired_batches_are_cleaned_up(): void
    {
        Storage::fake('local');
        config(['attendance.temp_hours' => 1]);
        $id = 'f39e45cf-7890-4788-a8d2-8b5a2a3c7c34';
        Storage::disk('local')->put("attendance/{$id}/index.json", '{}');
        $path = Storage::disk('local')->path("attendance/{$id}");
        touch($path, time() - 7200);

        $this->assertSame(1, (new TemporaryFileService())->cleanupExpired());
        $this->assertDirectoryDoesNotExist($path);
    }

    private function downloadLink(string $html): string
    {
        preg_match('/href="([^"]*\/download\/[a-f0-9-]+)"/', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        return html_entity_decode($matches[1]);
    }

    public function test_random_download_token_is_not_authorized_across_sessions(): void
    {
        $this->get('/download/'.str_repeat('a', 36))->assertNotFound();
    }
}
