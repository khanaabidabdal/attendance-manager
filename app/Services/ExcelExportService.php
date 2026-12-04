<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelExportService
{
    public function generate(array $rows, ?string $sourceFile = null): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = AttendanceXmlParser::REQUIRED;
        if ($sourceFile !== null) $headers[] = 'SourceFile';
        foreach ($headers as $i => $header) {
            $cell = $sheet->getCell([$i + 1, 1]);
            $cell->setValueExplicit($header, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

        $line = 2;
        foreach ($rows as $row) {
            $col = 1;
            foreach (AttendanceXmlParser::REQUIRED as $header) {
                $value = $this->formulaSafe((string) $row[$header]);
                $sheet->getCell([$col, $line])->setValueExplicit($value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $col++;
            }
            if ($sourceFile !== null) {
                $source = array_key_exists('SourceFile', $row) ? (string)$row['SourceFile'] : $sourceFile;
                $sheet->getCell([$col, $line])->setValueExplicit($this->formulaSafe($source), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $line++;
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $lastCol = $sheet->getHighestColumn();
        foreach (range('A', $lastCol) as $column) $sheet->getColumnDimension($column)->setAutoSize(true);
        $sheet->getStyle('A1:'.$lastCol.'1')->getFont()->setBold(true);

        $path = tempnam(sys_get_temp_dir(), 'attendance_');
        (new Xlsx($spreadsheet))->save($path);
        $bytes = file_get_contents($path);
        @unlink($path);
        $spreadsheet->disconnectWorksheets();
        return $bytes;
    }

    private function formulaSafe(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
