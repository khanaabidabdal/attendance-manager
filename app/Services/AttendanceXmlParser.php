<?php

namespace App\Services;

use RuntimeException;
use XMLReader;

class AttendanceXmlParser
{
    public const REQUIRED = ['Pin','sTime','MachineName','checktype','sensorid','sDate'];

    public function parse(string $path): array
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) throw new RuntimeException('The source file could not be read.');
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $bytes)) throw new RuntimeException('DTD and entity declarations are not allowed.');

        $reader = new XMLReader();
        $reader->XML($bytes, null, LIBXML_NONET | LIBXML_NOBLANKS);
        $reader->setParserProperty(XMLReader::LOADDTD, false);

        $rows = [];
        $machines = [];
        $sensors = [];
        $invalid = [];
        $dates = [];
        $signatures = [];
        $duplicates = 0;
        $total = 0;
        $valid = 0;
        $metadata = '';

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) continue;
            if ($reader->name === 'METADATA') {
                $metadata = $reader->readOuterXml();
                $reader->next();
                continue;
            }
            if ($reader->name !== 'ROW') continue;

            $total++;
            $attrs = [];
            $attributeCount = $reader->attributeCount;
            for ($i = 0; $i < $attributeCount; $i++) {
                $reader->moveToAttributeNo($i);
                $attrs[$reader->name] = $reader->value;
            }
            $reader->moveToElement();
            $missing = array_values(array_filter(self::REQUIRED, fn ($key) => !array_key_exists($key, $attrs)));
            $row = array_merge(array_fill_keys(self::REQUIRED, ''), $attrs);
            $row['_missing'] = $missing;
            $row['_valid_date'] = $this->validDate($row['sDate']);
            if (!$row['_valid_date']) {
                $invalid[] = ['row' => $total, 'reason' => $missing ? 'Missing attributes' : 'Invalid attendance date'];
            } else {
                $valid++;
                $dates[$row['sDate']] = true;
            }
            if ($row['MachineName'] !== '') $machines[$row['MachineName']] = true;
            if ($row['sensorid'] !== '') $sensors[$row['sensorid']] = true;
            $signature = json_encode($attrs, JSON_UNESCAPED_UNICODE);
            $signatures[$signature] = ($signatures[$signature] ?? 0) + 1;
            if ($signatures[$signature] > 1) $duplicates++;
            $rows[] = $row;
        }
        $reader->close();
        if (!preg_match('/<DATAPACKET\b/i', $bytes) || !preg_match('/<ROWDATA\b/i', $bytes)) {
            throw new RuntimeException('Unsupported XML structure: DATAPACKET/ROWDATA is missing.');
        }

        $isoDates = [];
        foreach (array_keys($dates) as $date) {
            $iso = $this->toIso($date);
            if ($iso !== '') $isoDates[$iso] = true;
        }
        $sorted = array_keys($isoDates);
        sort($sorted);
        preg_match('/^<\?xml[^>]*\?>/i', $bytes, $declaration);
        preg_match('/<DATAPACKET\b([^>]*)>/i', $bytes, $rootMatch);

        return [
            'rows' => $rows,
            'total' => $total,
            'valid' => $valid,
            'invalid' => $invalid,
            'machines' => array_keys($machines),
            'sensors' => array_keys($sensors),
            'earliest' => $sorted[0] ?? null,
            'latest' => end($sorted) ?: null,
            'distinct_dates' => count($sorted),
            'duplicates' => $duplicates,
            'declaration' => $declaration[0] ?? '',
            'root_attributes' => trim($rootMatch[1] ?? ''),
            'metadata' => $metadata,
        ];
    }

    public function validDate(string $date): bool
    {
        if (!preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $date)) return false;
        [$d,$m,$y] = array_map('intval', explode('/', $date));
        return checkdate($m, $d, $y);
    }

    public function toIso(string $date): string
    {
        if (!$this->validDate($date)) return '';
        [$d,$m,$y] = explode('/', $date);
        return sprintf('%04d-%02d-%02d', (int) $y, (int) $m, (int) $d);
    }
}
