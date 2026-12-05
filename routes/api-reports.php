<?php

use App\Http\Controllers\Api\Reports\BroadsheetController;
use App\Http\Controllers\Api\Reports\ReportCardController;
use App\Http\Controllers\Api\Reports\ReportCardSettingController;
use App\Http\Controllers\Api\Reports\ReportCommentController;
use App\Http\Controllers\Api\Reports\ResultExportController;
use App\Http\Controllers\Api\Reports\TraitRatingController;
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

// Patch 13 — report card style + the school's skills & behaviour list (management only).
Route::middleware(['auth:sanctum', 'school.active', 'role:proprietor|principal|exam_officer', EnsureCurrentAcademicContext::class])->group(function () {
    Route::get('report-card-settings', [ReportCardSettingController::class, 'show']);
    Route::put('report-card-settings', [ReportCardSettingController::class, 'updateTemplate']);
    Route::put('report-card-traits', [ReportCardSettingController::class, 'syncTraits']);
});

// Patch 13 — rating each student's skills & behaviour (class teacher of that class, or management)
// and the printable class broadsheet. The controllers check which class a teacher may use.
Route::middleware(['auth:sanctum', 'school.active', 'role:proprietor|principal|exam_officer|teacher', EnsureCurrentAcademicContext::class])->group(function () {
    Route::get('trait-ratings', [TraitRatingController::class, 'index']);
    Route::put('trait-ratings', [TraitRatingController::class, 'save']);
    Route::get('classes/{schoolClassId}/broadsheet', [BroadsheetController::class, 'show']);
});
