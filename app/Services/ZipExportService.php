<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class ZipExportService
{
    public function create(array $entries, string $summary): string
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance_zip_');
        if ($path === false) throw new RuntimeException('Could not create a temporary ZIP file.');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create ZIP bundle.');
        $used = [];
        $closed = false;
        try {
            foreach ($entries as $entry) {
                $name = $this->collisionSafe($entry['name'], $used);
                if (!$zip->addFromString($name, $entry['bytes'])) {
                    throw new RuntimeException('Could not add an export file to the ZIP bundle.');
                }
            }
            if (!$zip->addFromString('export-summary.txt', $summary)) {
                throw new RuntimeException('Could not add the ZIP export summary.');
            }
            if (!$zip->close()) {
                throw new RuntimeException('Could not finish the ZIP bundle.');
            }
            $closed = true;
            $bytes = file_get_contents($path);
            if ($bytes === false) throw new RuntimeException('The generated ZIP file could not be read.');
            return $bytes;
        } finally {
            if (!$closed) $zip->close();
            if (is_file($path)) unlink($path);
        }
    }

    private function collisionSafe(string $name, array &$used): string
    {
        if ($name === '' || str_starts_with($name, '/') || str_starts_with($name, '\\') || preg_match('/^[A-Za-z]:/', $name)) {
            throw new RuntimeException('Unsafe ZIP path.');
        }
        $safe = str_replace('\\', '/', $name);
        $parts = explode('/', $safe);
        if (preg_match('/[\x00-\x1F]/', $safe) || in_array('..', $parts, true) || in_array('.', $parts, true) || in_array('', $parts, true)) {
            throw new RuntimeException('Unsafe ZIP path.');
        }
        $candidate = $safe;
        $n = 2;
        while (isset($used[strtolower($candidate)])) {
            $extension = pathinfo($safe, PATHINFO_EXTENSION);
            $base = $extension !== '' ? substr($safe, 0, -(strlen($extension) + 1)) : $safe;
            $candidate = $base.'_'.($n++).($extension !== '' ? '.'.$extension : '');
        }
        $used[strtolower($candidate)] = true;
        return $candidate;
    }
}
