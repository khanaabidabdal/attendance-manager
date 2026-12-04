<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class ZipExportService
{
    public function create(array $entries, string $summary): string
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance_zip_');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create ZIP bundle.');
        $used = [];
        foreach ($entries as $entry) {
            $name = $this->collisionSafe($entry['name'], $used);
            $zip->addFromString($name, $entry['bytes']);
        }
        $zip->addFromString('export-summary.txt', $summary);
        $zip->close();
        $bytes = file_get_contents($path);
        @unlink($path);
        return $bytes;
    }

    private function collisionSafe(string $name, array &$used): string
    {
        $safe = str_replace('\\', '/', ltrim($name, '/'));
        if (str_contains($safe, '../') || str_starts_with($safe, '/')) throw new RuntimeException('Unsafe ZIP path.');
        $candidate = $safe;
        $n = 2;
        while (isset($used[$candidate])) {
            $extension = pathinfo($safe, PATHINFO_EXTENSION);
            $base = $extension !== '' ? substr($safe, 0, -(strlen($extension) + 1)) : $safe;
            $candidate = $base.'_'.($n++).($extension !== '' ? '.'.$extension : '');
        }
        $used[$candidate] = true;
        return $candidate;
    }
}
