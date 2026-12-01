<?php

use Illuminate\Support\Facades\Route;
use Modules\Production\Http\Controllers\WeeklyFarmReportController;
use Modules\Production\Http\Controllers\WeeklyProductionEntryController;
use Modules\Production\Http\Controllers\WeeklyProductionHistoryController;

Route::middleware(['web', 'auth', 'verified'])->get('organizations/{organizationId}/production/history', WeeklyProductionHistoryController::class)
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
    });
