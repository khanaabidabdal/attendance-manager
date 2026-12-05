<?php

namespace Tests\Unit;

use App\Services\ExcelExportService;
use App\Services\XmlExportService;
use App\Services\ZipExportService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PHPUnit\Framework\TestCase;

class ExportSecurityTest extends TestCase
{
    public function test_xml_row_count_and_metadata_are_preserved(): void
    {
        $analysis = [
            'declaration' => '<?xml version="1.0" standalone="yes"?>',
            'root_attributes' => 'Version="2.0"',
            'metadata' => '<METADATA><FIELDS/></METADATA>',
        ];
        $rows = [
            ['Pin'=>'0001','sTime'=>'06:45','MachineName'=>'Factory1','checktype'=>'I','sensorid'=>'102','sDate'=>'25/08/2025','Custom'=>'text'],
            ['Pin'=>'0002','sTime'=>'17:15','MachineName'=>'Factory1','checktype'=>'0','sensorid'=>'102','sDate'=>'25/08/2025','Custom'=>'text'],
        ];
        $xml = (new XmlExportService())->generate($analysis, $rows);
        $this->assertSame(2, substr_count($xml, '<ROW '));
        $this->assertStringContainsString('Pin="0001"', $xml);
        $this->assertStringContainsString('<METADATA>', $xml);
    }

    public function test_excel_formula_injection_is_neutralized(): void
    {
        $bytes = (new ExcelExportService())->generate([
            ['Pin'=>'=CMD','sTime'=>'07:00','MachineName'=>'A','checktype'=>'I','sensorid'=>'1','sDate'=>'25/08/2025'],
        ]);
        $this->assertGreaterThan(1000, strlen($bytes));
        $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($path, $bytes);
        $book = IOFactory::load($path);
        $this->assertSame(DataType::TYPE_STRING, $book->getActiveSheet()->getCell('A2')->getDataType());
        $this->assertSame('=CMD', $book->getActiveSheet()->getCell('A2')->getValue());
        unlink($path);
        $book->disconnectWorksheets();
    }

    public function test_combined_excel_has_text_identifiers_and_source_file_column(): void
    {
        $row = ['Pin'=>'0003936','sTime'=>'07:00','MachineName'=>'Factory1','checktype'=>'0','sensorid'=>'00102','sDate'=>'25/08/2025','SourceFile'=>'Factory1-1.xml'];
        $bytes = (new ExcelExportService())->generate([$row], 'Combined');
        $path = tempnam(sys_get_temp_dir(), 'xlsx-combined');
        file_put_contents($path, $bytes);
        $book = IOFactory::load($path);
        $sheet = $book->getActiveSheet();
        $this->assertSame('SourceFile', $sheet->getCell('G1')->getValue());
        $this->assertSame('0003936', $sheet->getCell('A2')->getValue());
        $this->assertSame('0', $sheet->getCell('D2')->getValue());
        $this->assertSame('Factory1-1.xml', $sheet->getCell('G2')->getValue());
        unlink($path);
        $book->disconnectWorksheets();
    }

    public function test_zip_collision_is_disambiguated_and_traversal_is_rejected(): void
    {
        $service = new ZipExportService();
        $bytes = $service->create([
            ['name'=>'2025-08-25/XML/Factory.xml','bytes'=>'first'],
            ['name'=>'2025-08-25/xml/factory.xml','bytes'=>'second'],
        ], 'summary');
        $path = tempnam(sys_get_temp_dir(), 'zip-test');
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertSame(3, $zip->numFiles);
        $this->assertNotSame($zip->getNameIndex(0), $zip->getNameIndex(1));
        $zip->close();
        unlink($path);

        $this->expectException(\RuntimeException::class);
        $service->create([['name'=>'../outside.xml','bytes'=>'unsafe']], 'summary');
    }
}
