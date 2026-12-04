<?php

return [
    'max_upload_kb' => (int) env('ATTENDANCE_MAX_UPLOAD_KB', 10240),
    'max_files' => (int) env('ATTENDANCE_MAX_FILES', 20),
    'max_range_days' => (int) env('ATTENDANCE_MAX_RANGE_DAYS', 366),
    'temp_hours' => (int) env('ATTENDANCE_TEMP_HOURS', 24),
];
