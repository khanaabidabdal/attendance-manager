<?php

namespace App\Http\Controllers;

use App\Services\AttendanceXmlParser;
use App\Services\TemporaryFileService;
use Illuminate\Http\Request;
use RuntimeException;

class AttendanceController extends Controller
{
    public function index(TemporaryFileService $files)
    {
        $id = $files->batchId();
        $data = $files->readJson($id);
        $summary = $this->summary($data);
        return view('attendance.index', [
            'sources' => $data['sources'] ?? [],
            'summary' => $summary,
            'preview' => $data['preview'] ?? [],
            'dates' => $data['selected_dates'] ?? [],
        ]);
    }

    public function upload(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser)
    {
        $request->validate([
            'xml_files.*' => ['required','file','mimes:xml','max:'.config('attendance.max_upload_kb')],
        ]);
        $uploadFiles = $request->file('xml_files', []);
        if (count($uploadFiles) > config('attendance.max_files')) {
            return back()->withErrors(['xml_files' => 'Too many files in one batch.']);
        }
        $id = $files->batchId();
        $data = $files->readJson($id);
        $sources = $data['sources'] ?? [];
        $usedNames = array_column($sources, 'filename');

        foreach ($uploadFiles as $upload) {
            $originalName = $upload->getClientOriginalName();
            $safeName = $this->safeFilename($originalName);
            $storedName = $safeName;
            $n = 2;
            while (in_array($storedName, $usedNames, true)) {
                $info = pathinfo($safeName);
                $storedName = ($info['filename'] ?? 'file').'_'.($n++).'.'.($info['extension'] ?? 'xml');
            }
            $usedNames[] = $storedName;
            $path = $files->storeUpload($id, $storedName, file_get_contents($upload->getRealPath()));
            $absolute = $files->absolutePath($path);
            $entry = [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'filename' => $originalName,
                'stored_name' => $storedName,
                'path' => $path,
                'size' => $upload->getSize(),
                'status' => 'Valid',
                'error' => null,
            ];
            try {
                $analysis = $parser->parse($absolute);
                $entry['analysis'] = $analysis;
                if (!empty($analysis['invalid'])) $entry['status'] = 'Warnings';
            } catch (RuntimeException $e) {
                $entry['status'] = 'Invalid';
                $entry['error'] = $e->getMessage();
                $entry['analysis'] = null;
            }
            $sources[] = $entry;
        }
        $data['sources'] = $sources;
        $files->writeJson($id, $data);
        return redirect()->route('attendance.index')->with('success', 'Upload processing completed.');
    }

    public function preview(Request $request, TemporaryFileService $files, AttendanceXmlParser $parser)
    {
        $request->validate([
            'mode' => 'required|in:single,range',
            'date' => 'nullable|required_if:mode,single|date_format:Y-m-d',
            'start' => 'nullable|required_if:mode,range|date_format:Y-m-d',
            'end' => 'nullable|required_if:mode,range|date_format:Y-m-d',
        ]);
        $id = $files->batchId();
        $data = $files->readJson($id);
        $dates = $request->mode === 'single'
            ? [$request->date]
            : (new \App\Services\AttendanceDateFilter())->inclusiveDates($request->start, $request->end);
        if (count($dates) > config('attendance.max_range_days')) return back()->withErrors(['range' => 'The selected range exceeds the configured limit.']);
        $selectedIds = $request->input('sources', []);
        $preview = [];
        $counts = [];
        foreach ($data['sources'] ?? [] as $source) {
            if ($selectedIds && !in_array($source['id'], $selectedIds, true)) continue;
            if (empty($source['analysis'])) continue;
            $matches = (new \App\Services\AttendanceDateFilter())->rowsForDates($source['analysis']['rows'], $dates);
            $counts[$source['filename']] = count($matches);
            foreach ($matches as $row) $preview[] = array_merge($row, ['SourceFile' => $source['filename']]);
        }
        $page = max(1, (int)$request->input('page', 1));
        $perPage = 50;
        $data['preview'] = array_slice($preview, ($page - 1) * $perPage, $perPage);
        $data['preview_total'] = count($preview);
        $data['preview_page'] = $page;
        $data['selected_dates'] = $dates;
        $data['selected_source_ids'] = $selectedIds;
        $data['matching_counts'] = $counts;
        $files->writeJson($id, $data);
        return redirect()->route('attendance.index');
    }

    public function clear(TemporaryFileService $files)
    {
        $id = $files->batchId();
        $files->clear($id);
        return redirect()->route('attendance.index')->with('success', 'The current batch was cleared.');
    }

    private function summary(array $data): array
    {
        $sources = $data['sources'] ?? [];
        $machines = [];
        $records = 0;
        $invalid = 0;
        foreach ($sources as $source) {
            $analysis = $source['analysis'] ?? null;
            if (!$analysis) continue;
            $records += $analysis['total'];
            $invalid += count($analysis['invalid']);
            foreach ($analysis['machines'] as $machine) $machines[$machine] = true;
        }
        return [
            'files' => count($sources),
            'machines' => count($machines),
            'records' => $records,
            'invalid' => $invalid,
            'matching' => $data['preview_total'] ?? 0,
        ];
    }

    private function safeFilename(string $filename): string
    {
        $name = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]/', '_', basename($filename));
        return trim($name, '. ') ?: 'attendance.xml';
    }
}
