<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ExportController;

Route::get('/', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('/upload', [AttendanceController::class, 'upload'])->name('attendance.upload');
Route::post('/clear', [AttendanceController::class, 'clear'])->name('attendance.clear');
Route::post('/preview', [AttendanceController::class, 'preview'])->name('attendance.preview');
Route::post('/export/xml', [ExportController::class, 'xml'])->name('export.xml');
Route::post('/export/excel', [ExportController::class, 'excel'])->name('export.excel');
Route::post('/export/zip', [ExportController::class, 'zip'])->name('export.zip');
Route::get('/download/{token}', [ExportController::class, 'download'])->name('export.download');
