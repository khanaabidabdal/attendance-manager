<?php

namespace App\Services;

use Generator;
use RuntimeException;
use XMLReader;

class AttendanceXmlParser
{
    public const REQUIRED = ['Pin', 'sTime', 'MachineName', 'checktype', 'sensorid', 'sDate'];

    public function analyze(string $path): array
    {
        return $this->summarize($path, false);
    }

    public function parse(string $path): array
    {
        return $this->summarize($path, true);
    }

    public function iterateRows(string $path): Generator
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The XML source file is not readable.');
        }

        $reader = new XMLReader();
        $previousErrorMode = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('The XML source could not be opened.');
            }
            $reader->setParserProperty(XMLReader::LOADDTD, false);
            $rootSeen = false;
            $metadataSeen = false;
            $rowDataSeen = false;

            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('DTD and entity declarations are not allowed.');
                }
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if (!$rootSeen) {
                    if ($reader->name !== 'DATAPACKET' || $reader->depth !== 0) {
                        throw new RuntimeException('Unsupported XML structure: DATAPACKET must be the document root.');
                    }
                    $rootSeen = true;
                    continue;
                }

                if ($reader->name === 'METADATA') {
                    if ($reader->depth !== 1 || $metadataSeen) {
                        throw new RuntimeException('Unsupported XML structure: expected one direct METADATA element.');
                    }
                    $metadataSeen = true;
                    continue;
                }
                if ($reader->name === 'ROWDATA') {
                    if ($reader->depth !== 1 || $rowDataSeen) {
                        throw new RuntimeException('Unsupported XML structure: expected one direct ROWDATA element.');
                    }
                    $rowDataSeen = true;
                    continue;
                }

                if ($reader->name !== 'ROW') {
                    continue;
                }
                if (!$rowDataSeen || $reader->depth !== 2) {
                    throw new RuntimeException('Unsupported XML structure: ROW must be inside ROWDATA.');
                }

                $attributeCount = $reader->attributeCount;
                $attributes = [];
                for ($i = 0; $i < $attributeCount; $i++) {
                    $reader->moveToAttributeNo($i);
                    $attributes[$reader->name] = $reader->value;
                }
                $reader->moveToElement();

                $missing = array_values(array_filter(
                    self::REQUIRED,
                    static fn (string $key): bool => !array_key_exists($key, $attributes)
                ));
                $row = $attributes;
                foreach (self::REQUIRED as $key) {
                    $row[$key] ??= '';
                }
                $row['_missing'] = $missing;
                $row['_valid_date'] = $this->validDate($row['sDate']);
                yield $row;
            }

            $errors = libxml_get_errors();
            if ($errors !== []) {
                throw new RuntimeException('Malformed XML: the source is not well-formed.');
            }
            if (!$rootSeen || !$metadataSeen || !$rowDataSeen) {
                throw new RuntimeException('Unsupported XML structure: DATAPACKET/METADATA/ROWDATA is required.');
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    public function validDate(string $date): bool
    {
        if (!preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $date)) {
            return false;
        }
        [$day, $month, $year] = array_map('intval', explode('/', $date));
        return checkdate($month, $day, $year);
    }

    public function toIso(string $date): string
    {
        if (!$this->validDate($date)) {
            return '';
        }
        [$day, $month, $year] = explode('/', $date);
        return sprintf('%04d-%02d-%02d', (int) $year, (int) $month, (int) $day);
    }

    private function summarize(string $path, bool $includeRows): array
    {
        $rows = [];
        $machines = [];
        $sensors = [];
        $pins = [];
        $dates = [];
        $signatures = [];
        $invalid = 0;
        $missingAttributes = 0;
        $duplicates = 0;
        $total = 0;

        foreach ($this->iterateRows($path) as $row) {
            $total++;
            $machines[$row['MachineName']] = true;
            $sensors[$row['sensorid']] = true;
            $pins[$row['Pin']] = true;

            if ($row['_valid_date']) {
                $dates[$this->toIso($row['sDate'])] = true;
            } else {
                $invalid++;
            }
            if ($row['_missing'] !== []) {
                $missingAttributes++;
            }

            $originalAttributes = array_diff_key($row, ['_missing' => true, '_valid_date' => true]);
            $signature = hash('sha256', json_encode($originalAttributes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if (isset($signatures[$signature])) {
                $duplicates++;
            } else {
                $signatures[$signature] = true;
            }

            if ($includeRows) {
                $rows[] = $row;
            }
        }

        $sortedDates = array_keys($dates);
        sort($sortedDates, SORT_STRING);
        return [
            'rows' => $rows,
            'total' => $total,
            'valid' => $total - $invalid,
            'invalid' => $invalid,
            'missing_attributes' => $missingAttributes,
            'machines' => array_values(array_filter(array_keys($machines), static fn ($value) => $value !== '')),
            'sensors' => array_values(array_filter(array_keys($sensors), static fn ($value) => $value !== '')),
            'pins' => array_values(array_filter(array_keys($pins), static fn ($value) => $value !== '')),
            'earliest' => $sortedDates[0] ?? null,
            'latest' => end($sortedDates) ?: null,
            'dates' => $sortedDates,
            'distinct_dates' => count($sortedDates),
            'duplicates' => $duplicates,
            'declaration' => $this->declaration($path),
            'root_attributes' => $this->rootAttributes($path),
            'metadata' => $this->metadata($path),
        ];
    }

    private function declaration(string $path): string
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The XML source could not be read.');
        }
        $head = fread($handle, 4096);
        fclose($handle);
        preg_match('/^(?:\xEF\xBB\xBF)?(<\?xml[^>]*\?>)/i', $head, $matches);
        return $matches[1] ?? '<?xml version="1.0" standalone="yes"?>';
    }

    private function rootAttributes(string $path): string
    {
        $reader = new XMLReader();
        if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('The XML source could not be opened.');
        }
        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->depth !== 0) continue;
                if ($reader->name !== 'DATAPACKET') {
                    throw new RuntimeException('Unsupported XML structure: DATAPACKET root is missing.');
                }
                $attributes = [];
                $count = $reader->attributeCount;
                for ($i = 0; $i < $count; $i++) {
                    $reader->moveToAttributeNo($i);
                    $attributes[] = $reader->name.'="'.htmlspecialchars($reader->value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'"';
                }
                return implode(' ', $attributes);
            }
        } finally {
            $reader->close();
        }
        throw new RuntimeException('Unsupported XML structure: DATAPACKET root is missing.');
    }

    private function metadata(string $path): string
    {
        $reader = new XMLReader();
        if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('The XML source could not be opened.');
        }
        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'METADATA') {
                    return $reader->readOuterXml();
                }
            }
        } finally {
            $reader->close();
        }
        return '';
    }
}
