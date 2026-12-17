<?php

use Illuminate\Support\Facades\Route;
use Modules\Production\Http\Controllers\WeeklyFarmReportController;
use Modules\Production\Http\Controllers\WeeklyProductionEntryController;
use Modules\Production\Http\Controllers\WeeklyProductionImportController;

Route::middleware(['web', 'auth', 'verified'])->get('organizations/{organizationId}/production/history', [WeeklyFarmReportController::class, 'show'])
    ->whereNumber('organizationId')->name('production.history');

Route::middleware(['web', 'auth', 'verified'])->prefix('organizations/{organizationId}/production/entry')
    ->where(['organizationId' => '[0-9]+'])->name('production.entry.')->controller(WeeklyProductionEntryController::class)->group(function () {
        Route::get('/', 'create')->name('create');
        Route::post('/preview', 'preview')->name('preview');
        Route::get('/{token}', 'review')->whereUuid('token')->name('review');
        Route::post('/{token}/confirm', 'confirm')->whereUuid('token')->name('confirm');
    });

Route::middleware(['web', 'auth', 'verified'])->prefix('organizations/{organizationId}/production/weekly-report')
    ->where(['organizationId' => '[0-9]+'])->controller(WeeklyFarmReportController::class)->name('production.report.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('download', 'download')->middleware('throttle:6,1')->name('download');
        Route::patch('quantity', 'updateQuantity')->name('quantity.update');
    });

Route::middleware(['web', 'auth', 'verified'])->prefix('organizations/{organizationId}/production/{kind}/upload')
    ->where(['organizationId' => '[0-9]+', 'kind' => 'actual|estimate'])
    ->name('production.upload.')->controller(WeeklyProductionImportController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/download', 'download')->middleware('throttle:12,1')->name('download');
        Route::post('/preview', 'preview')->middleware('throttle:12,1')->name('preview');
        Route::post('/{token}/confirm', 'confirm')->whereUuid('token')->block()->middleware('throttle:12,1')->name('confirm');
    });
