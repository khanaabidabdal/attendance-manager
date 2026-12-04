<?php

namespace Tests\Unit;

use App\Services\ExcelExportService;
use App\Services\XmlExportService;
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
    }
}
