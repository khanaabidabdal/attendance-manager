<?php

namespace App\Console\Commands;

use App\Services\TemporaryFileService;
use Illuminate\Console\Command;

class CleanupAttendanceFiles extends Command
{
    protected $signature = 'attendance:cleanup';
    protected $description = 'Remove expired temporary attendance batches';

    public function handle(TemporaryFileService $files): int
    {
        $count = $files->cleanupExpired();
        $this->info("Removed {$count} expired attendance batch(es).");
        return self::SUCCESS;
    }
}
