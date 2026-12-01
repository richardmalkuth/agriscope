<?php

use Illuminate\Support\Facades\Route;
use Modules\Inspections\Http\Controllers\CorrectiveTaskController;
use Modules\Inspections\Http\Controllers\OperationalIssueController;
use Modules\Inspections\Http\Middleware\RequireInspectionAccess;

Route::middleware(['web', 'auth', 'verified', RequireInspectionAccess::class])
    ->prefix('organizations/{organizationId}/operational-issues')->name('issues.')
    ->where(['organizationId' => '[0-9]+', 'issueId' => '[0-9]+', 'taskId' => '[0-9]+'])->group(function () {
        Route::get('/', [OperationalIssueController::class, 'index'])->name('index');
        Route::get('create', [OperationalIssueController::class, 'create'])->name('create');
        Route::post('/', [OperationalIssueController::class, 'store'])->name('store');
        Route::get('{issueId}', [OperationalIssueController::class, 'show'])->name('show');
        Route::get('{issueId}/tasks/create', [CorrectiveTaskController::class, 'create'])->name('tasks.create');
        Route::post('{issueId}/tasks', [CorrectiveTaskController::class, 'store'])->name('tasks.store');
        Route::post('{issueId}/tasks/{taskId}/transition', [CorrectiveTaskController::class, 'transition'])->name('tasks.transition');
    });
