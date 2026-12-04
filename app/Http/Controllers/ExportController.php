<?php

namespace App\Http\Controllers;

use App\Services\AttendanceDateFilter;
use App\Services\ExcelExportService;
use App\Services\TemporaryFileService;
use App\Services\XmlExportService;
use App\Services\ZipExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function xml(Request $request, TemporaryFileService $files, XmlExportService $xmls)
    {
        $data = $this->batchData($request, $files);
        if (!$data) return back()->withErrors(['export' => 'No active batch.']);
        [$dates, $sources] = $this->selection($request, $data);
        $outputs = [];
        foreach ($sources as $source) {
            if (empty($source['analysis'])) continue;
            $rows = (new AttendanceDateFilter())->rowsForDates($source['analysis']['rows'], $dates);
            $name = count($dates) === 1
                ? $xmls->dailyName($source['filename'], $dates[0])
                : $xmls->rangeName($source['filename'], $dates[0], $dates[count($dates)-1]);
            $outputs[] = ['name' => $name, 'bytes' => $xmls->generate($source['analysis'], $rows)];
        }
        if (count($outputs) === 1) return $this->storeAndRedirect($files, $data['_batch'], $outputs[0]['name'], $outputs[0]['bytes']);
        $zip = (new ZipExportService())->create($outputs, $this->summaryText($data, $dates, $sources, $outputs));
        return $this->storeAndRedirect($files, $data['_batch'], 'Attendance_'.($dates[0]??'range').'_to_'.($dates[count($dates)-1]??'range').'.zip', $zip);
    }

    public function excel(Request $request, TemporaryFileService $files, ExcelExportService $excels)
    {
        $data = $this->batchData($request, $files);
        if (!$data) return back()->withErrors(['export' => 'No active batch.']);
        [$dates, $sources] = $this->selection($request, $data);
        $combined = [];
        $outputs = [];
        foreach ($sources as $source) {
            if (empty($source['analysis'])) continue;
            $rows = (new AttendanceDateFilter())->rowsForDates($source['analysis']['rows'], $dates);
            $base = pathinfo($source['filename'], PATHINFO_FILENAME);
            $name = count($dates) === 1
                ? $base.'_'.$dates[0].'.xlsx'
                : $base.'_'.$dates[0].'_to_'.$dates[count($dates)-1].'.xlsx';
            $bytes = $excels->generate($rows);
            $outputs[] = ['name' => $name, 'bytes' => $bytes];
            foreach ($rows as $row) $combined[] = array_merge($row, ['SourceFile' => $source['filename']]);
        }
        if ($request->boolean('combined') && $combined !== []) {
            $bytes = $excels->generate($combined, 'Combined');
            return $this->storeAndRedirect($files, $data['_batch'], 'Attendance_combined_'.$dates[0].'_to_'.$dates[count($dates)-1].'.xlsx', $bytes);
        }
        if (count($outputs) === 1) return $this->storeAndRedirect($files, $data['_batch'], $outputs[0]['name'], $outputs[0]['bytes']);
        $zip = (new ZipExportService())->create($outputs, $this->summaryText($data, $dates, $sources, $outputs));
        return $this->storeAndRedirect($files, $data['_batch'], 'Attendance_Excel_'.$dates[0].'_to_'.$dates[count($dates)-1].'.zip', $zip);
    }

    public function zip(Request $request, TemporaryFileService $files, XmlExportService $xmls, ExcelExportService $excels, ZipExportService $zips)
    {
        $data = $this->batchData($request, $files);
        if (!$data) return back()->withErrors(['export' => 'No active batch.']);
        [$dates, $sources] = $this->selection($request, $data);
        $entries = [];
        $option = $request->input('bundle', 'both');
        foreach ($dates as $date) {
            foreach ($sources as $source) {
                if (empty($source['analysis'])) continue;
                $rows = (new AttendanceDateFilter())->rowsForDates($source['analysis']['rows'], [$date]);
                if (!$request->boolean('generate_empty') && !$rows) continue;
                $base = pathinfo($source['filename'], PATHINFO_FILENAME);
                if ($option !== 'excel') {
                    $entries[] = ['name' => $date.'/XML/'.$xmls->dailyName($source['filename'], $date), 'bytes' => $xmls->generate($source['analysis'], $rows)];
                }
                if ($option !== 'xml') {
                    $entries[] = ['name' => $date.'/Excel/'.$base.'_'.$date.'.xlsx', 'bytes' => $excels->generate($rows)];
                }
            }
        }
        $zipBytes = $zips->create($entries, $this->summaryText($data, $dates, $sources, $entries));
        $name = 'Attendance_'.$dates[0].'_to_'.$dates[count($dates)-1].'.zip';
        return $this->storeAndRedirect($files, $data['_batch'], $name, $zipBytes);
    }

    public function download(Request $request, string $token, TemporaryFileService $files)
    {
        $data = $files->readJson($files->batchId());
        $download = null;
        foreach ($data['downloads'] ?? [] as $item) {
            if (hash_equals($item['token'], $token)) { $download = $item; break; }
        }
        if (!$download) abort(404);
        $absolute = $files->absolutePath($download['path']);
        return response()->download($absolute, $download['name']);
    }

    private function batchData(Request $request, TemporaryFileService $files): ?array
    {
        $id = $files->batchId();
        $data = $files->readJson($id);
        if (!$data) return null;
        $data['_batch'] = $id;
        return $data;
    }

    private function selection(Request $request, array $data): array
    {
        $dates = $request->input('dates');
        if (is_string($dates)) $dates = array_values(array_filter(explode(',', $dates)));
        if (!$dates) {
            $mode = $request->input('mode', 'single');
            $dates = $mode === 'range'
                ? (new AttendanceDateFilter())->inclusiveDates($request->input('start'), $request->input('end'))
                : [$request->input('date')];
        }
        $ids = $request->input('sources', []);
        $sources = array_values(array_filter($data['sources'] ?? [], function ($source) use ($ids) {
            return !$ids || in_array($source['id'], $ids, true);
        }));
        return [$dates, $sources];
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

    private function summaryText(array $data, array $dates, array $sources, array $outputs): string
    {
        $lines = [
            'Attendance XML Manager export summary',
            'Selected date range: '.($dates[0] ?? '').' to '.($dates[count($dates)-1] ?? ''),
        ];
        foreach ($sources as $source) {
            $count = 0;
            $analysis = $source['analysis'] ?? null;
            if ($analysis) $count = count((new AttendanceDateFilter())->rowsForDates($analysis['rows'], $dates));
            $lines[] = 'Source: '.$source['filename'].' | matching records: '.$count.' | invalid date rows: '.count($analysis['invalid'] ?? []);
        }
        $lines[] = 'Generated files: '.count($outputs);
        $lines[] = 'No employee-level records are included in this summary.';
        return implode("\n", $lines);
    }
}
