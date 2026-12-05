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
        $this->assertSame(5, $analysis['total']);
        $this->assertSame(1, $analysis['invalid']);
        $this->assertSame(['0001','0001','0001','0002','0003'], array_column($analysis['rows'], 'Pin'));
        $this->assertSame(1, $analysis['duplicates']);
        $this->assertSame('2025-08-25', $analysis['earliest']);
        $rows = (new AttendanceDateFilter())->rowsForDates($analysis['rows'], ['2025-08-25']);
        $this->assertCount(3, $rows);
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
        $started = microtime(true);
        $parser = new AttendanceXmlParser();
        $total = 0;
        $paths = [];
        for ($file = 0; $file < 11; $file++) {
            $path = tempnam(sys_get_temp_dir(), 'attendance-large');
            $paths[] = $path;
            $handle = fopen($path, 'w');
            fwrite($handle, '<?xml version="1.0" standalone="yes"?><DATAPACKET Version="2.0"><METADATA><FIELDS/></METADATA><ROWDATA>');
            $count = $file === 10 ? 22720 : 22728;
            for ($i = 0; $i < $count; $i++) {
                fwrite($handle, '<ROW Pin="'.str_pad((string)($i % 500), 4, '0', STR_PAD_LEFT).'" sTime="07:00" MachineName="Factory'.($file % 3 + 1).'" checktype="I" sensorid="102" sDate="25/08/2025"/>');
            }
            fwrite($handle, '</ROWDATA></DATAPACKET>');
            fclose($handle);
            $analysis = $parser->analyze($path);
            $total += $analysis['total'];
            $this->assertSame($count, $analysis['valid']);
        }
        $this->assertSame(250000, $total);
        $peakMemory = memory_get_peak_usage(true);
        $elapsed = microtime(true) - $started;
        $this->assertLessThan(128 * 1024 * 1024, $peakMemory);
        if (getenv('ATTENDANCE_PROFILE_LARGE') === '1') {
            fwrite(STDOUT, sprintf("Large dataset: %d rows / 11 files in %.2fs; peak PHP memory %.1f MiB\n", $total, $elapsed, $peakMemory / 1024 / 1024));
        }
        foreach ($paths as $path) unlink($path);
    }

    public function test_malformed_xml_is_rejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance-malformed');
        file_put_contents($path, '<DATAPACKET><ROWDATA><ROW Pin="1"></ROWDATA></DATAPACKET>');
        try {
            $this->expectException(\RuntimeException::class);
            (new AttendanceXmlParser())->analyze($path);
        } finally {
            unlink($path);
        }
    }

    public function test_pin_and_machine_filters_are_exact_and_keep_leading_zeroes(): void
    {
        $parser = new AttendanceXmlParser();
        $analysis = $parser->parse(dirname(__DIR__).'/Fixtures/pin-filter.xml');
        $rows = $analysis['rows'];
        $this->assertSame(['2025-08-25', '2025-08-26'], $analysis['dates']);
        $this->assertSame('2025-08-25', $analysis['earliest']);
        $this->assertSame('2025-08-26', $analysis['latest']);
        $filter = new AttendanceDateFilter();
        $matched = array_values(array_filter($rows, fn ($row) => $filter->matches($row, [
            'pins' => ['3936', '003936'],
            'machines' => ['Factory1'],
            'start' => '2025-08-25',
            'end' => '2025-08-25',
        ])));
        $this->assertSame(['3936'], array_column($matched, 'Pin'));
        $this->assertCount(1, $matched);
        $leadingZero = array_values(array_filter($rows, fn ($row) => $filter->matches($row, [
            'pins' => ['003936'],
            'machines' => ['Factory2'],
        ])));
        $this->assertSame(['003936'], array_column($leadingZero, 'Pin'));
    }

    public function test_inclusive_range_and_rejects_reversed_order(): void
    {
        $filter = new AttendanceDateFilter();
        $this->assertSame(['2024-02-28', '2024-02-29', '2024-03-01'], $filter->inclusiveDates('2024-02-28', '2024-03-01'));
        $this->expectException(\InvalidArgumentException::class);
        $filter->inclusiveDates('2025-08-26', '2025-08-25');
    }
}
