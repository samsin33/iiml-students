<?php

use App\Http\Controllers\Api\AiRecommendationController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DatasetController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\ImportErrorController;
use App\Http\Controllers\Api\LookupController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StudentController;
use App\Services\Import\DatasetLibrary;
use Illuminate\Support\Facades\Route;

Route::get('dashboard', DashboardController::class)->name('dashboard');
Route::get('lookups', LookupController::class)->name('lookups');

Route::prefix('imports')->name('imports.')->group(function (): void {
    Route::get('template', [DatasetController::class, 'template'])->name('template');
    Route::get('/', [ImportController::class, 'index'])->name('index');
    Route::post('/', [ImportController::class, 'store'])->middleware('throttle:imports')->name('store');
    Route::get('{import}', [ImportController::class, 'show'])->whereNumber('import')->name('show');
    Route::delete('{import}', [ImportController::class, 'destroy'])->whereNumber('import')->name('destroy');
    Route::get('{import}/errors', [ImportErrorController::class, 'index'])->whereNumber('import')->name('errors.index');
    Route::get('{import}/errors/export', [ImportErrorController::class, 'export'])->whereNumber('import')->name('errors.export');
});

Route::prefix('datasets')->name('datasets.')->group(function (): void {
    Route::post('sample/import', [DatasetController::class, 'importSample'])->middleware('throttle:imports')->name('sample.import');
    Route::get('{dataset}', [DatasetController::class, 'download'])->whereIn('dataset', array_keys(DatasetLibrary::DATASETS))->name('download');
});

Route::prefix('students')->name('students.')->controller(StudentController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('{student}', 'show')->whereNumber('student')->name('show');
    Route::get('{student}/performance', 'performance')->whereNumber('student')->name('performance');
});

Route::prefix('analytics')->name('analytics.')->controller(AnalyticsController::class)->group(function (): void {
    Route::get('overview', 'overview')->name('overview');
    Route::get('subjects', 'subjects')->name('subjects');
    Route::get('classes', 'classes')->name('classes');
    Route::get('trends', 'trends')->name('trends');
    Route::get('learning-gaps', 'learningGaps')->name('learning-gaps');
    Route::get('risk-distribution', 'riskDistribution')->name('risk-distribution');
    Route::get('anomalies', 'anomalies')->name('anomalies');
    Route::get('correlations', 'correlations')->name('correlations');
});

Route::prefix('ai')->name('ai.')->controller(AiRecommendationController::class)->group(function (): void {
    Route::get('status', 'status')->name('status');
    Route::post('test-connection', 'testConnection')->middleware('throttle:ai')->name('test-connection');
    Route::get('recommendations', 'index')->name('recommendations.index');
    Route::get('recommendations/{recommendation}', 'show')->whereNumber('recommendation')->name('recommendations.show');

    Route::get('students/{student}/recommendations/latest', 'latestForStudent')->whereNumber('student')->name('students.latest');
    Route::post('students/{student}/recommendations', 'generateForStudent')->whereNumber('student')->middleware('throttle:ai')->name('students.generate');
    Route::post('students/{student}/recommendations/fallback', 'fallbackForStudent')->whereNumber('student')->name('students.fallback');

    Route::get('classes/{class}/insights/latest', 'latestForClass')->whereNumber('class')->name('classes.latest');
    Route::post('classes/{class}/insights', 'generateForClass')->whereNumber('class')->middleware('throttle:ai')->name('classes.generate');
    Route::post('classes/{class}/insights/fallback', 'fallbackForClass')->whereNumber('class')->name('classes.fallback');

    Route::get('institution/insights/latest', 'latestForInstitution')->name('institution.latest');
    Route::post('institution/insights', 'generateForInstitution')->middleware('throttle:ai')->name('institution.generate');
    Route::post('institution/insights/fallback', 'fallbackForInstitution')->name('institution.fallback');
});

Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function (): void {
    Route::get('overview', 'overview')->name('overview');
    Route::get('students/{student}', 'student')->whereNumber('student')->name('student');
    Route::get('classes/{class}', 'schoolClass')->whereNumber('class')->name('class');
    Route::get('subjects', 'subjects')->name('subjects');
    Route::get('learning-gaps', 'learningGaps')->name('learning-gaps');
    Route::get('attention', 'attention')->name('attention');
    Route::get('risk-analysis', 'riskAnalysis')->name('risk-analysis');
    Route::get('management-summary', 'managementSummary')->name('management-summary');
});

Route::prefix('settings')->name('settings.')->controller(SettingsController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::put('/', 'update')->name('update');
    Route::post('reset', 'reset')->name('reset');
});
