<?php

namespace App\Services;

class XmlExportService
{
    public function generate(array $analysis, iterable $rows): string
    {
        $declaration = $analysis['declaration'] ?: '<?xml version="1.0" standalone="yes"?>';
        $root = 'DATAPACKET'.($analysis['root_attributes'] ? ' '.$analysis['root_attributes'] : '');
        $xml = $declaration."\n<".$root.">\n";
        $xml .= $analysis['metadata'] ?: "<METADATA><FIELDS></FIELDS></METADATA>";
        $xml .= "\n<ROWDATA>\n";
        foreach ($rows as $row) {
            $attrs = [];
            foreach ($row as $key => $value) {
                if (!str_starts_with((string)$key, '_') && $key !== 'SourceFile') {
                    $attrs[] = $key.'="'.htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'"';
                }
            }
            $xml .= '<ROW '.implode(' ', $attrs).'/>'."\n";
        }
        $xml .= "</ROWDATA>\n</DATAPACKET>\n";
        return $xml;
    }

    public function safeName(string $name): string
    {
        $name = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]/', '_', basename($name));
        $name = trim($name, ". ");
        $stem = strtoupper(pathinfo($name, PATHINFO_FILENAME));
        if (preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/', $stem)) {
            $name = '_'.$name;
        }
        return $name ?: 'attendance.xml';
    }

    public function rangeName(string $original, string $start, string $end): string
    {
        $original = pathinfo($original, PATHINFO_FILENAME);
        return $this->safeName($original.'_'.$start.'_to_'.$end.'.xml');
    }

    public function dailyName(string $original, string $date): string
    {
        $original = pathinfo($original, PATHINFO_FILENAME);
        return $this->safeName($original.'_'.$date.'.xml');
    }
}
