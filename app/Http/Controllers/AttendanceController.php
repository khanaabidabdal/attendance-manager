<?php

namespace App\Http\Controllers;

use App\Services\AttendanceDateFilter;
use App\Services\AttendanceXmlParser;
use App\Services\TemporaryFileService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class AttendanceController extends Controller
{
    public function index(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser)
    {
        $id = $files->batchId();
        $data = $this->normalizeBatch($files->readJson($id), $files, $parser);
        $filters = $data['filters'] ?? $this->defaultFilters();
        $page = max(1, (int) $request->query('page', 1));
        [$preview, $summary] = $this->previewRows($data, $filters, $page, $files, $parser);

        return view('attendance.index', [
            'sources' => $data['sources'] ?? [],
            'summary' => $summary,
            'preview' => $preview,
            'filters' => $filters,
            'page' => $page,
            'pages' => max(1, (int) ceil($summary['matching'] / 50)),
            'availablePins' => $this->availableValues($data['sources'] ?? [], 'pins'),
            'availableMachines' => $this->availableValues($data['sources'] ?? [], 'machines'),
            'availableDates' => $this->availableValues($data['sources'] ?? [], 'dates'),
        ]);
    }

    public function upload(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser)
    {
        $request->validate([
            'xml_files' => ['required', 'array', 'max:'.config('attendance.max_files')],
            'xml_files.*' => ['required', 'file', 'max:'.config('attendance.max_upload_kb')],
        ]);

        $id = $files->batchId();
        $data = $this->normalizeBatch($files->readJson($id), $files, $parser);
        $sources = $data['sources'] ?? [];
        $usedStoredNames = array_column($sources, 'stored_name');

        foreach ($request->file('xml_files', []) as $upload) {
            $originalName = $upload->getClientOriginalName();
            $safeName = $this->safeFilename($originalName);
            $storedName = $safeName;
            $suffix = 2;
            while (in_array($storedName, $usedStoredNames, true)) {
                $info = pathinfo($safeName);
                $storedName = ($info['filename'] ?? 'file').'_'.$suffix++.'.'.($info['extension'] ?? 'xml');
            }
            $usedStoredNames[] = $storedName;
            $path = $files->storeUpload($id, $storedName, $upload->getRealPath());
            $entry = [
                'id' => (string) Str::uuid(),
                'filename' => $originalName,
                'stored_name' => $storedName,
                'path' => $path,
                'size' => $upload->getSize(),
                'status' => 'Valid',
                'error' => null,
            ];
            try {
                $entry['analysis'] = $parser->analyze($files->absolutePath($path));
                if ($entry['analysis']['invalid'] > 0 || $entry['analysis']['missing_attributes'] > 0) {
                    $entry['status'] = 'Warnings';
                }
            } catch (RuntimeException $exception) {
                $entry['status'] = 'Invalid';
                $entry['error'] = $exception->getMessage();
                $entry['analysis'] = null;
            }
            $sources[] = $entry;
        }

        $data['sources'] = $this->labelDuplicateSources($sources);
        $data['filters'] ??= $this->defaultFilters();
        $files->writeJson($id, $data);
        return redirect()->route('attendance.index')->with('success', 'Upload processing completed.');
    }

    public function preview(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser)
    {
        $request->validate([
            'mode' => ['required', 'in:all,single,range'],
            'date' => ['nullable', 'required_if:mode,single', 'date_format:Y-m-d'],
            'start' => ['nullable', 'required_if:mode,range', 'date_format:Y-m-d'],
            'end' => ['nullable', 'required_if:mode,range', 'date_format:Y-m-d'],
            'pins' => ['nullable', 'string', 'max:10000'],
            'machines' => ['nullable', 'array'],
            'machines.*' => ['string', 'max:255'],
            'sources' => ['nullable', 'array'],
            'sources.*' => ['string'],
        ]);

        $mode = $request->string('mode')->toString();
        $start = $mode === 'single' ? $request->input('date') : ($mode === 'range' ? $request->input('start') : null);
        $end = $mode === 'single' ? $start : ($mode === 'range' ? $request->input('end') : null);
        if ($start && $end) {
            if ($start > $end) return back()->withErrors(['range' => 'The start date must not be after the end date.'])->withInput();
            $days = count((new AttendanceDateFilter())->inclusiveDates($start, $end));
            if ($days > config('attendance.max_range_days')) {
                return back()->withErrors(['range' => 'The selected range exceeds the configured limit.'])->withInput();
            }
        }

        $id = $files->batchId();
        $data = $this->normalizeBatch($files->readJson($id), $files, $parser);
        $knownSources = array_column($data['sources'] ?? [], 'id');
        $selectedSources = array_values(array_intersect($request->input('sources', []), $knownSources));
        $data['filters'] = [
            'mode' => $mode,
            'start' => $start,
            'end' => $end,
            'pins' => trim((string) $request->input('pins', '')),
            'machines' => array_values(array_unique($request->input('machines', []))),
            'sources' => $selectedSources,
        ];
        $files->writeJson($id, $data);
        return redirect()->route('attendance.index');
    }

    public function clear(TemporaryFileService $files)
    {
        $files->clear($files->batchId());
        return redirect()->route('attendance.index')->with('success', 'The current batch was cleared.');
    }

    private function normalizeBatch(array $data, TemporaryFileService $files, AttendanceXmlParser $parser): array
    {
        $changed = false;
        foreach ($data['sources'] ?? [] as &$source) {
            if (!empty($source['analysis']['rows'])) {
                $source['analysis'] = $parser->analyze($files->absolutePath($source['path']));
                $changed = true;
            }
        }
        unset($source);
        $data['sources'] = $this->labelDuplicateSources($data['sources'] ?? []);
        if (!isset($data['filters'])) {
            $data['filters'] = $this->defaultFilters();
            $changed = true;
        }
        if ($changed) {
            unset($data['preview'], $data['preview_total']);
            $files->writeJson($files->batchId(), $data);
        }
        return $data;
    }

    private function previewRows(array $data, array $filters, int $page, TemporaryFileService $files, AttendanceXmlParser $parser): array
    {
        $filter = new AttendanceDateFilter();
        $pins = $this->pins($filters['pins'] ?? '');
        $matchFilters = ['pins' => $pins, 'machines' => $filters['machines'] ?? [], 'start' => $filters['start'] ?? null, 'end' => $filters['end'] ?? null];
        $sources = $data['sources'] ?? [];
        $sourceIds = $filters['sources'] ?? [];
        $matching = 0;
        $pinCounts = [];
        $machineCounts = [];
        $sourceCounts = [];
        $preview = [];
        $skip = ($page - 1) * 50;

        foreach ($sources as $source) {
            if (empty($source['analysis']) || ($sourceIds && !in_array($source['id'], $sourceIds, true))) continue;
            foreach ($parser->iterateRows($files->absolutePath($source['path'])) as $row) {
                if (!$filter->matches($row, $matchFilters)) continue;
                $matching++;
                if ($row['Pin'] !== '') $pinCounts[$row['Pin']] = true;
                if ($row['MachineName'] !== '') $machineCounts[$row['MachineName']] = true;
                $sourceCounts[$source['id']] = $source['display_name'] ?? $source['filename'];
                if ($matching > $skip && count($preview) < 50) {
                    $preview[] = $row + ['SourceFile' => $source['display_name'] ?? $source['filename']];
                }
            }
        }

        $summary = [
            'files' => count($sources),
            'machines' => count($machineCounts),
            'records' => array_sum(array_map(static fn ($source) => $source['analysis']['total'] ?? 0, $sources)),
            'invalid' => array_sum(array_map(static fn ($source) => $source['analysis']['invalid'] ?? 0, $sources)),
            'matching' => $matching,
            'employees' => count($pinCounts),
            'sources' => array_values($sourceCounts),
            'machine_names' => array_keys($machineCounts),
        ];
        return [$preview, $summary];
    }

    private function pins(string $pins): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', $pins)),
            static fn (string $pin): bool => $pin !== ''
        )));
    }

    private function defaultFilters(): array
    {
        return ['mode' => 'all', 'start' => null, 'end' => null, 'pins' => '', 'machines' => [], 'sources' => []];
    }

    private function availableValues(array $sources, string $key): array
    {
        $values = [];
        foreach ($sources as $source) {
            foreach ($source['analysis'][$key] ?? [] as $value) $values[(string) $value] = true;
        }
        $result = array_keys($values);
        sort($result, SORT_STRING);
        return $result;
    }

    private function labelDuplicateSources(array $sources): array
    {
        $totals = array_count_values(array_column($sources, 'filename'));
        $seen = [];
        foreach ($sources as &$source) {
            $name = $source['filename'];
            $seen[$name] = ($seen[$name] ?? 0) + 1;
            $source['display_name'] = ($totals[$name] ?? 0) > 1
                ? $name.' ('.$seen[$name].')'
                : $name;
        }
        unset($source);
        return $sources;
    }

    private function safeFilename(string $filename): string
    {
        $name = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]/', '_', basename($filename));
        return trim($name, '. ') ?: 'attendance.xml';
    }
}
