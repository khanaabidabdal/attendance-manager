<?php

namespace App\Services;

use DateTimeImmutable;

class AttendanceDateFilter
{
    public function rowsForDates(array $rows, array $dates): array
    {
        $selected = array_fill_keys($dates, true);
        return array_values(array_filter($rows, function ($row) use ($selected) {
            if (empty($row['_valid_date'])) return false;
            [$d,$m,$y] = explode('/', $row['sDate']);
            $iso = sprintf('%04d-%02d-%02d', (int)$y, (int)$m, (int)$d);
            return isset($selected[$iso]);
        }));
    }

    public function inclusiveDates(string $start, string $end): array
    {
        $cursor = new DateTimeImmutable($start);
        $last = new DateTimeImmutable($end);
        $dates = [];
        while ($cursor <= $last) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }
        return $dates;
    }
}
