<?php

namespace App\Services;

use DateTimeImmutable;

class AttendanceDateFilter
{
    public function matches(array $row, array $filters): bool
    {
        if (empty($row['_valid_date'])) {
            return false;
        }

        $pins = $filters['pins'] ?? [];
        if ($pins !== [] && !in_array((string) $row['Pin'], $pins, true)) {
            return false;
        }
        $machines = $filters['machines'] ?? [];
        if ($machines !== [] && !in_array((string) $row['MachineName'], $machines, true)) {
            return false;
        }
        $start = $filters['start'] ?? null;
        $end = $filters['end'] ?? null;
        if ($start !== null || $end !== null) {
            $iso = $this->toIso($row['sDate']);
            if ($start !== null && $iso < $start) return false;
            if ($end !== null && $iso > $end) return false;
        }
        return true;
    }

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
        if ($start > $end) {
            throw new \InvalidArgumentException('The start date must not be after the end date.');
        }
        $cursor = new DateTimeImmutable($start);
        $last = new DateTimeImmutable($end);
        $dates = [];
        while ($cursor <= $last) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }
        return $dates;
    }

    public function toIso(string $date): string
    {
        [$day, $month, $year] = explode('/', $date);
        return sprintf('%04d-%02d-%02d', (int) $year, (int) $month, (int) $day);
    }
}
