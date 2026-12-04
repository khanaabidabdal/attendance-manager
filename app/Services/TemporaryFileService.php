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

    public function storeUpload(string $id, string $filename, string $contents): string
    {
        $path = $this->batchPath($id).'/original/'.basename($filename);
        Storage::disk('local')->put($path, $contents);
        return $path;
    }

    public function absolutePath(string $path): string
    {
        return Storage::disk('local')->path($path);
    }

    public function writeJson(string $id, array $data): void
    {
        Storage::disk('local')->put($this->batchPath($id).'/index.json', json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    public function readJson(string $id): array
    {
        $path = $this->batchPath($id).'/index.json';
        return Storage::disk('local')->exists($path)
            ? (json_decode((string) Storage::disk('local')->get($path), true) ?: [])
            : [];
    }

    public function writeDownload(string $id, string $name, string $contents): array
    {
        $token = (string) Str::uuid();
        $path = $this->batchPath($id).'/downloads/'.$token.'_'.$name;
        Storage::disk('local')->put($path, $contents);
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
            if (filemtime($dir) < $cutoff) {
                $disk->deleteDirectory('attendance/'.basename($dir));
                $count++;
            }
        }
        return $count;
    }
}
