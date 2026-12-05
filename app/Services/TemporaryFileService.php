<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TemporaryFileService
{
    public function batchId(): string
    {
        $id = session('attendance_batch');
        if (is_string($id) && preg_match('/\A[a-f0-9-]{36}\z/', $id)) return $id;
        $id = (string) Str::uuid();
        session(['attendance_batch' => $id]);
        return $id;
    }

    public function batchPath(string $id): string
    {
        return 'attendance/'.$id;
    }

    public function storeUpload(string $id, string $filename, string $sourcePath): string
    {
        $path = $this->batchPath($id).'/original/'.basename($filename);
        $stream = fopen($sourcePath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('The uploaded XML file could not be opened.');
        }
        try {
            if (!Storage::disk('local')->writeStream($path, $stream)) {
                throw new \RuntimeException('The uploaded XML file could not be stored.');
            }
        } finally {
            fclose($stream);
        }
        return $path;
    }

    public function absolutePath(string $path): string
    {
        return Storage::disk('local')->path($path);
    }

    public function writeJson(string $id, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!Storage::disk('local')->put($this->batchPath($id).'/index.json', $json)) {
            throw new \RuntimeException('The attendance batch index could not be saved.');
        }
        $directory = Storage::disk('local')->path($this->batchPath($id));
        if (is_dir($directory)) touch($directory);
    }

    public function readJson(string $id): array
    {
        $path = $this->batchPath($id).'/index.json';
        if (!Storage::disk('local')->exists($path)) return [];
        $data = json_decode((string) Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \RuntimeException('The attendance batch index has an invalid format.');
        return $data;
    }

    public function writeDownload(string $id, string $name, string $contents): array
    {
        $token = (string) Str::uuid();
        $path = $this->batchPath($id).'/downloads/'.$token.'_'.$name;
        if (!Storage::disk('local')->put($path, $contents)) {
            throw new \RuntimeException('The generated download could not be stored.');
        }
        return ['token' => $token, 'name' => $name, 'path' => $path];
    }

    public function clear(string $id): void
    {
        Storage::disk('local')->deleteDirectory($this->batchPath($id));
        session()->forget('attendance_batch');
    }

    public function cleanupExpired(): int
    {
        $disk = Storage::disk('local');
        $base = $disk->path('attendance');
        if (!is_dir($base)) return 0;
        $count = 0;
        $cutoff = time() - config('attendance.temp_hours') * 3600;
        foreach (glob($base.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (preg_match('/\A[a-f0-9-]{36}\z/i', basename($dir)) && filemtime($dir) < $cutoff) {
                $disk->deleteDirectory('attendance/'.basename($dir));
                $count++;
            }
        }
        return $count;
    }
}
