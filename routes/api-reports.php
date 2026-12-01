<?php

use App\Http\Controllers\Api\Reports\ReportCardController;
use App\Http\Controllers\Api\Reports\ReportCommentController;
use App\Http\Controllers\Api\Reports\ResultExportController;
use App\Http\Middleware\EnsureCurrentAcademicContext;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'school.active', 'role:proprietor|principal|exam_officer|teacher|parent|student', EnsureCurrentAcademicContext::class])->group(function () {
    Route::get('report-cards/{studentId}/download-url', [ReportCardController::class, 'requestDownloadUrl']);
    Route::get('report-cards/{studentId}', [ReportCardController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'school.active', 'role:proprietor|principal|teacher', EnsureCurrentAcademicContext::class])->group(function () {
    Route::get('classes/{schoolClassId}/report-cards/export', [ReportCardController::class, 'classBulk']);
});

Route::get('report-cards/{studentId}/download/{termId}', [ReportCardController::class, 'showSigned'])
    ->name('report-card.download');

Route::middleware(['auth:sanctum', 'school.active', 'role:proprietor|principal|exam_officer', EnsureCurrentAcademicContext::class])->group(function () {
    Route::get('results/export', [ResultExportController::class, 'export']);
});

// The principal's report-card remarks and the closing / next-term dates.
Route::middleware(['auth:sanctum', 'school.active', 'role:proprietor|principal', EnsureCurrentAcademicContext::class])->group(function () {
    Route::get('report-comments', [ReportCommentController::class, 'index']);
    Route::post('report-comments/generate', [ReportCommentController::class, 'generate'])->middleware('throttle:30,1');
    Route::put('report-comments', [ReportCommentController::class, 'save']);
    Route::put('report-comments/term-dates', [ReportCommentController::class, 'termDates']);
});
