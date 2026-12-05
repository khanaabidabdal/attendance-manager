<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class ExcelExportService
{
    public function generate(iterable $rows, ?string $sourceFile = null): string
    {
        $cachePath = tempnam(sys_get_temp_dir(), 'attendance_cells_');
        if ($cachePath === false) throw new RuntimeException('Could not create temporary spreadsheet storage.');
        $cache = new SqliteCellCache($cachePath);
        Settings::setCache($cache);
        $spreadsheet = null;
        $path = tempnam(sys_get_temp_dir(), 'attendance_xlsx_');
        if ($path === false) {
            Settings::setCache(null);
            $cache->close();
            throw new RuntimeException('Could not create a temporary XLSX file.');
        }
        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $headers = AttendanceXmlParser::REQUIRED;
            if ($sourceFile !== null) $headers[] = 'SourceFile';
            foreach ($headers as $i => $header) {
                $sheet->getCell([$i + 1, 1])->setValueExplicit($header, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }

            $line = 2;
            foreach ($rows as $row) {
                $col = 1;
                foreach (AttendanceXmlParser::REQUIRED as $header) {
                    $sheet->getCell([$col++, $line])->setValueExplicit((string) $row[$header], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                if ($sourceFile !== null) {
                    $source = array_key_exists('SourceFile', $row) ? (string) $row['SourceFile'] : $sourceFile;
                    $sheet->getCell([$col, $line])->setValueExplicit($source, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $line++;
            }
            $sheet->freezePane('A2');
            $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
            $lastCol = $sheet->getHighestColumn();
            $widths = [14, 12, 24, 14, 14, 14, 32];
            foreach (range('A', $lastCol) as $index => $column) {
                $sheet->getColumnDimension($column)->setWidth($widths[$index] ?? 22);
            }
            $sheet->getStyle('A1:'.$lastCol.'1')->getFont()->setBold(true);

            (new Xlsx($spreadsheet))->save($path);
            $bytes = file_get_contents($path);
            if ($bytes === false) throw new RuntimeException('The generated XLSX file could not be read.');
            return $bytes;
        } finally {
            $spreadsheet?->disconnectWorksheets();
            Settings::setCache(null);
            $cache->close();
            if (is_file($path)) unlink($path);
        }
    }
}
