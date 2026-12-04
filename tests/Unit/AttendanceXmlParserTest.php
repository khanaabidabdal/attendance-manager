<?php

namespace Tests\Unit;

use App\Services\AttendanceDateFilter;
use App\Services\AttendanceXmlParser;
use PHPUnit\Framework\TestCase;

class AttendanceXmlParserTest extends TestCase
{
    public function test_valid_fixture_parses_and_filters_without_deduplication(): void
    {
        $fixture = dirname(__DIR__).'/Fixtures/valid.xml';
        $analysis = (new AttendanceXmlParser())->parse($fixture);
        $this->assertSame(4, $analysis['total']);
        $this->assertCount(1, $analysis['invalid']);
        $this->assertSame(['0001','0001','0002','0003'], array_column($analysis['rows'], 'Pin'));
        $this->assertSame('2025-08-25', $analysis['earliest']);
        $rows = (new AttendanceDateFilter())->rowsForDates($analysis['rows'], ['2025-08-25']);
        $this->assertCount(2, $rows);
    }

    public function test_strict_calendar_validation(): void
    {
        $parser = new AttendanceXmlParser();
        $this->assertTrue($parser->validDate('29/02/2024'));
        $this->assertFalse($parser->validDate('29/02/2025'));
        $this->assertFalse($parser->validDate('31/04/2025'));
        $this->assertFalse($parser->validDate('2025-08-25'));
    }

    public function test_rejects_dtd(): void
    {
        $this->expectException(\RuntimeException::class);
        $path = tempnam(sys_get_temp_dir(), 'xml');
        file_put_contents($path, '<!DOCTYPE DATAPACKET [<!ENTITY x "xx">]><DATAPACKET><ROWDATA/></DATAPACKET>');
        (new AttendanceXmlParser())->parse($path);
    }

    public function test_large_synthetic_dataset(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance-large');
        $handle = fopen($path, 'w');
        fwrite($handle, '<?xml version="1.0" standalone="yes"?><DATAPACKET Version="2.0"><METADATA><FIELDS/></METADATA><ROWDATA>');
        for ($i = 1; $i <= 200000; $i++) {
            fwrite($handle, '<ROW Pin="'.str_pad((string)($i % 500), 4, '0', STR_PAD_LEFT).'" sTime="07:00" MachineName="Factory1" checktype="I" sensorid="102" sDate="25/08/2025"/>');
        }
        fwrite($handle, '</ROWDATA></DATAPACKET>');
        fclose($handle);
        $analysis = (new AttendanceXmlParser())->parse($path);
        $this->assertSame(200000, $analysis['total']);
        $this->assertSame(200000, $analysis['valid']);
        @unlink($path);
    }
}
