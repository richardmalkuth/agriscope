<?php

use Illuminate\Support\Facades\Route;
use Modules\Production\Http\Controllers\WeeklyProductionHistoryController;

Route::middleware(['web', 'auth', 'verified'])->get('organizations/{organizationId}/production/history', WeeklyProductionHistoryController::class)
    ->whereNumber('organizationId')->name('production.history');
