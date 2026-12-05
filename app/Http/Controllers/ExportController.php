<?php

namespace App\Http\Controllers;

use App\Services\AttendanceDateFilter;
use App\Services\AttendanceXmlParser;
use App\Services\ExcelExportService;
use App\Services\TemporaryFileService;
use App\Services\XmlExportService;
use App\Services\ZipExportService;
use Illuminate\Http\Request;
use Generator;

class ExportController extends Controller
{
    public function xml(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser, XmlExportService $xmls)
    {
        [$data, $filters, $sources, $dates] = $this->context($request, $files);
        $entries = $this->xmlEntries($sources, $filters, $dates, $parser, $xmls, $files, $request->boolean('split_pins'));
        if (count($entries) === 1) {
            return $this->storeAndRedirect($files, $data['_batch'], $entries[0]['name'], $entries[0]['bytes']);
        }
        $bytes = (new ZipExportService())->create($entries, $this->summaryText($sources, $filters, $dates, $parser, $files));
        $name = 'Attendance_XML_'.$this->dateLabel($dates).'.zip';
        return $this->storeAndRedirect($files, $data['_batch'], $name, $bytes);
    }

    public function excel(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser, ExcelExportService $excels, XmlExportService $names)
    {
        [$data, $filters, $sources, $dates] = $this->context($request, $files);
        $splitPins = $request->boolean('split_pins');
        $entries = [];
        if ($request->boolean('combined')) {
            foreach ($this->pinGroups($filters, $splitPins) as $pin) {
                $groupFilters = $this->forPin($filters, $pin);
                $rows = $this->combinedRows($sources, $groupFilters, $dates, $parser, $files);
                $suffix = $pin === null ? '' : '_PIN-'.$pin;
                $entries[] = [
                    'name' => 'Attendance_combined'.$suffix.'_'.$this->dateLabel($dates).'.xlsx',
                    'bytes' => $excels->generate($rows, 'Combined'),
                ];
            }
        } else {
            foreach ($sources as $source) {
                foreach ($this->pinGroups($filters, $splitPins) as $pin) {
                    $groupFilters = $this->forPin($filters, $pin);
                    $rows = $this->matchingRows($source, $groupFilters, $dates, $parser, $files);
                    $base = pathinfo($source['filename'], PATHINFO_FILENAME);
                    $suffix = $pin === null ? '' : '_PIN-'.$pin;
                    $range = $this->dateSuffix($filters, $dates);
                    $entries[] = [
                        'name' => $names->safeName($base.$suffix.$range.'.xlsx'),
                        'bytes' => $excels->generate($rows),
                    ];
                }
            }
        }
        if (count($entries) === 1) return $this->storeAndRedirect($files, $data['_batch'], $entries[0]['name'], $entries[0]['bytes']);
        $bytes = (new ZipExportService())->create($entries, $this->summaryText($sources, $filters, $dates, $parser, $files));
        return $this->storeAndRedirect($files, $data['_batch'], 'Attendance_Excel_'.$this->dateLabel($dates).'.zip', $bytes);
    }

    public function zip(
        Request $request,
        TemporaryFileService $files,
        AttendanceXmlParser $parser,
        XmlExportService $xmls,
        ExcelExportService $excels,
        ZipExportService $zips
    ) {
        $request->validate(['bundle' => ['nullable', 'in:both,xml,excel']]);
        [$data, $filters, $sources, $dates] = $this->context($request, $files);
        $bundle = $request->input('bundle', 'both');
        $generateEmpty = $request->boolean('generate_empty', true);
        $entries = [];

        foreach ($dates as $date) {
            $dateFilters = $filters;
            $dateFilters['start'] = $date;
            $dateFilters['end'] = $date;
            foreach ($sources as $source) {
                foreach ($this->pinGroups($filters, $request->boolean('split_pins')) as $pin) {
                    $groupFilters = $this->forPin($dateFilters, $pin);
                    if (!$generateEmpty && !$this->hasMatches($source, $groupFilters, $parser, $files)) continue;
                    $base = pathinfo($source['filename'], PATHINFO_FILENAME);
                    $pinSuffix = $pin === null ? '' : '_PIN-'.$pin;
                    if ($bundle !== 'excel') {
                        $filename = $xmls->safeName($base.$pinSuffix.'_'.$date.'.xml');
                        $entries[] = [
                            'name' => $date.'/XML/'.$filename,
                            'bytes' => $xmls->generate(
                                $source['analysis'],
                                $this->matchingRows($source, $groupFilters, [$date], $parser, $files)
                            ),
                        ];
                    }
                    if ($bundle !== 'xml') {
                        $filename = $xmls->safeName($base.$pinSuffix.'_'.$date.'.xlsx');
                        $entries[] = [
                            'name' => $date.'/Excel/'.$filename,
                            'bytes' => $excels->generate(
                                $this->matchingRows($source, $groupFilters, [$date], $parser, $files)
                            ),
                        ];
                    }
                }
            }
        }

        $summary = $this->summaryText($sources, $filters, $dates, $parser, $files);
        $bytes = $zips->create($entries, $summary);
        return $this->storeAndRedirect($files, $data['_batch'], 'Attendance_'.$this->dateLabel($dates).'.zip', $bytes);
    }

    public function download(string $token, TemporaryFileService $files)
    {
        $data = $files->readJson($files->batchId());
        foreach ($data['downloads'] ?? [] as $download) {
            if (is_string($download['token'] ?? null) && hash_equals($download['token'], $token)) {
                $path = $files->absolutePath($download['path']);
                abort_unless(is_file($path), 404);
                return response()->download($path, $download['name']);
            }
        }
        abort(404);
    }

    private function context(Request $request, TemporaryFileService $files): array
    {
        $request->validate([
            'pins' => ['nullable', 'string', 'max:10000'],
            'machines' => ['nullable', 'array'],
            'machines.*' => ['string', 'max:255'],
            'sources' => ['nullable', 'array'],
            'sources.*' => ['string'],
        ]);
        $id = $files->batchId();
        $data = $files->readJson($id);
        abort_if(!$data, 422, 'Upload at least one XML source before exporting.');

        $saved = $data['filters'] ?? ['mode' => 'all', 'start' => null, 'end' => null, 'pins' => '', 'machines' => [], 'sources' => []];
        $mode = $request->input('mode', $saved['mode']);
        abort_unless(in_array($mode, ['all', 'single', 'range'], true), 422, 'Invalid date filter.');
        $start = $mode === 'single' ? $request->input('date', $saved['start']) : ($mode === 'range' ? $request->input('start', $saved['start']) : null);
        $end = $mode === 'single' ? $start : ($mode === 'range' ? $request->input('end', $saved['end']) : null);
        if ($start !== null) abort_unless($this->validIsoDate($start), 422, 'Invalid start date.');
        if ($end !== null) abort_unless($this->validIsoDate($end), 422, 'Invalid end date.');
        abort_if($mode === 'single' && !$start, 422, 'Choose a date before exporting.');
        abort_if($mode === 'range' && (!$start || !$end), 422, 'Choose both range dates before exporting.');
        if ($start && $end) {
            abort_if($start > $end, 422, 'The start date must not be after the end date.');
            abort_if(count((new AttendanceDateFilter())->inclusiveDates($start, $end)) > config('attendance.max_range_days'), 422, 'Date range exceeds the configured limit.');
        }
        $pinInput = (string) $request->input('pins', $saved['pins'] ?? '');
        $filters = [
            'mode' => $mode,
            'start' => $start,
            'end' => $end,
            'pins' => $this->pins($pinInput),
            'machines' => $request->input('machines', $saved['machines'] ?? []),
        ];
        $ids = $request->input('sources', $saved['sources'] ?? []);
        $sources = array_values(array_filter($data['sources'] ?? [], static fn ($source) => !$ids || in_array($source['id'], $ids, true)));
        $dates = $start && $end
            ? (new AttendanceDateFilter())->inclusiveDates($start, $end)
            : $this->availableDates($sources, $files);
        $data['_batch'] = $id;
        return [$data, $filters, $sources, $dates];
    }

    private function matchingRows(array $source, array $filters, array $dates, AttendanceXmlParser $parser, TemporaryFileService $files): Generator
    {
        if (empty($source['analysis'])) return;
        $filter = new AttendanceDateFilter();
        foreach ($parser->iterateRows($files->absolutePath($source['path'])) as $row) {
            if ($filter->matches($row, $filters)) yield $row;
        }
    }

    private function xmlEntries(array $sources, array $filters, array $dates, AttendanceXmlParser $parser, XmlExportService $xmls, TemporaryFileService $files, bool $splitPins): array
    {
        $entries = [];
        foreach ($sources as $source) {
            if (empty($source['analysis'])) continue;
            foreach ($this->pinGroups($filters, $splitPins) as $pin) {
                $groupFilters = $this->forPin($filters, $pin);
                $rows = $this->matchingRows($source, $groupFilters, $dates, $parser, $files);
                $base = pathinfo($source['filename'], PATHINFO_FILENAME);
                $pinSuffix = $pin === null ? '' : '_PIN-'.$pin;
                $suffix = $this->dateSuffix($filters, $dates);
                $name = $xmls->safeName($base.$pinSuffix.$suffix.'.xml');
                $entries[] = ['name' => $name, 'bytes' => $xmls->generate($source['analysis'], $rows)];
            }
        }
        return $entries;
    }

    private function pinGroups(array $filters, bool $splitPins): array
    {
        return $splitPins && ($filters['pins'] ?? []) !== [] ? $filters['pins'] : [null];
    }

    private function forPin(array $filters, ?string $pin): array
    {
        if ($pin !== null) $filters['pins'] = [$pin];
        return $filters;
    }

    private function combinedRows(array $sources, array $filters, array $dates, AttendanceXmlParser $parser, TemporaryFileService $files): Generator
    {
        foreach ($sources as $source) {
            foreach ($this->matchingRows($source, $filters, $dates, $parser, $files) as $row) {
                yield $row + ['SourceFile' => $source['display_name'] ?? $source['filename']];
            }
        }
    }

    private function hasMatches(array $source, array $filters, AttendanceXmlParser $parser, TemporaryFileService $files): bool
    {
        foreach ($this->matchingRows($source, $filters, [], $parser, $files) as $_) return true;
        return false;
    }

    private function availableDates(array $sources, TemporaryFileService $files): array
    {
        $dates = [];
        foreach ($sources as $source) {
            foreach ($source['analysis']['dates'] ?? [] as $date) $dates[$date] = true;
        }
        $result = array_keys($dates);
        sort($result, SORT_STRING);
        return $result;
    }

    private function pins(string $input): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $input)), static fn ($pin) => $pin !== '')));
    }

    private function validIsoDate(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches)) return false;
        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }

    private function dateSuffix(array $filters, array $dates): string
    {
        if (($filters['mode'] ?? 'all') === 'single' && $filters['start']) return '_'.$filters['start'];
        if (($filters['mode'] ?? 'all') === 'range' && $filters['start'] && $filters['end']) return '_'.$filters['start'].'_to_'.$filters['end'];
        return '';
    }

    private function dateLabel(array $dates): string
    {
        if ($dates === []) return 'all-dates';
        return $dates[0].(count($dates) > 1 ? '_to_'.$dates[count($dates) - 1] : '');
    }

    private function storeAndRedirect(TemporaryFileService $files, string $id, string $name, string $bytes)
    {
        $download = $files->writeDownload($id, $name, $bytes);
        $data = $files->readJson($id);
        $data['downloads'] = $data['downloads'] ?? [];
        $data['downloads'][] = $download;
        $files->writeJson($id, $data);
        return redirect()->route('attendance.index')->with('download', route('export.download', $download['token']));
    }

    private function summaryText(array $sources, array $filters, array $dates, AttendanceXmlParser $parser, TemporaryFileService $files): string
    {
        $lines = ['Attendance XML Manager export summary', 'Selected dates: '.($this->dateLabel($dates))];
        foreach ($sources as $source) {
            $count = 0;
            if (!empty($source['analysis'])) {
                foreach ($this->matchingRows($source, $filters, $dates, $parser, $files) as $_) $count++;
            }
            $lines[] = 'Source: '.$source['filename'].' | matching records: '.$count.' | invalid date rows: '.($source['analysis']['invalid'] ?? 0);
        }
        $lines[] = 'Generated files are listed in the archive.';
        $lines[] = 'No employee-level records are included in this summary.';
        return implode("\n", $lines);
    }
}
