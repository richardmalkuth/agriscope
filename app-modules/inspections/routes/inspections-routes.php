<?php

use Illuminate\Support\Facades\Route;
use Modules\Inspections\Http\Controllers\CompletionPhotoController;
use Modules\Inspections\Http\Controllers\CorrectiveTaskController;
use Modules\Inspections\Http\Controllers\OperationalIssueController;
use Modules\Inspections\Http\Controllers\PortalTaskController;
use Modules\Inspections\Http\Controllers\TaskPublicationController;
use Modules\Inspections\Http\Middleware\RequireInspectionAccess;

Route::middleware(['web', 'auth', 'verified', RequireInspectionAccess::class])
    ->prefix('organizations/{organizationId}/operational-issues')->name('issues.')
    ->where(['organizationId' => '[0-9]+', 'issueId' => '[0-9]+', 'taskId' => '[0-9]+'])->group(function () {
        Route::get('/', [OperationalIssueController::class, 'index'])->name('index');
        Route::get('tasks', [CorrectiveTaskController::class, 'index'])->name('tasks.index');
        Route::get('create', [OperationalIssueController::class, 'create'])->name('create');
        Route::post('/', [OperationalIssueController::class, 'store'])->name('store');
        Route::get('from-feedback/{feedbackId}', [OperationalIssueController::class, 'create'])->whereNumber('feedbackId')->name('feedback.create');
        Route::post('from-feedback/{feedbackId}', [OperationalIssueController::class, 'store'])->whereNumber('feedbackId')->name('feedback.store');
        Route::get('{issueId}', [OperationalIssueController::class, 'show'])->name('show');
        Route::post('{issueId}/history/{eventId}/completion-photo', [CompletionPhotoController::class, 'show'])
            ->whereNumber('eventId')->middleware('throttle:6,1')->name('completion-photo');
        Route::get('{issueId}/tasks/create', [CorrectiveTaskController::class, 'create'])->name('tasks.create');
        Route::post('{issueId}/tasks', [CorrectiveTaskController::class, 'store'])->name('tasks.store');
        Route::prefix('{issueId}/tasks/{taskId}/publications')->name('tasks.publications.')->controller(TaskPublicationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('{customerId}', 'publish')->whereNumber('customerId')->name('publish');
            Route::delete('{customerId}', 'withdraw')->whereNumber('customerId')->name('withdraw');
        });
        Route::post('{issueId}/tasks/{taskId}/transition', [CorrectiveTaskController::class, 'transition'])->name('tasks.transition');
    });

Route::middleware(['web', 'auth', 'verified'])->prefix('organizations/{organizationId}/customers/{customerId}/portal/corrective-tasks')
    ->where(['organizationId' => '[0-9]+', 'customerId' => '[0-9]+'])->name('portal-tasks.')->controller(PortalTaskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{taskId}', 'show')->whereNumber('taskId')->name('show');
    });
