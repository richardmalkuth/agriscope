<?php

use Illuminate\Support\Facades\Route;
use Modules\Inspections\Http\Controllers\CompletionPhotoController;
use Modules\Inspections\Http\Controllers\CorrectiveTaskController;
use Modules\Inspections\Http\Controllers\InspectionPreviewController;
use Modules\Inspections\Http\Controllers\OperationalIssueController;
use Modules\Inspections\Http\Controllers\PhotoPublicationController;
use Modules\Inspections\Http\Controllers\PortalTaskController;
use Modules\Inspections\Http\Controllers\TaskPublicationController;
use Modules\Inspections\Http\Controllers\WeeklyInspectionPublicationController;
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
        Route::get('from-inspection/{week}/{farmId}', [OperationalIssueController::class, 'createFromInspection'])
            ->where('week', '[0-9]{4}-W[0-9]{2}')->whereNumber('farmId')->name('inspection.create');
        Route::post('from-inspection/{week}/{farmId}', [OperationalIssueController::class, 'storeFromInspection'])
            ->where('week', '[0-9]{4}-W[0-9]{2}')->whereNumber('farmId')->name('inspection.store');
        Route::get('{issueId}', [OperationalIssueController::class, 'show'])->name('show');
        Route::post('{issueId}/history/{eventId}/completion-photo', [CompletionPhotoController::class, 'show'])
            ->whereNumber('eventId')->middleware('throttle:6,1')->name('completion-photo');
        Route::prefix('{issueId}/history/{eventId}/photo-publications')->whereNumber('eventId')->name('photos.')->controller(PhotoPublicationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('{customerId}', 'update')->whereNumber('customerId')->name('update');
        });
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
        Route::post('{taskId}/photos/{eventId}', 'photo')->whereNumber(['taskId', 'eventId'])->middleware('throttle:6,1')->name('photo');
        Route::get('{taskId}', 'show')->whereNumber('taskId')->name('show');
    });

Route::middleware(['web', 'auth', 'verified', RequireInspectionAccess::class])
    ->prefix('organizations/{organizationId}/pre-departure-inspection')->whereNumber('organizationId')
    ->name('inspection-upload.')->controller(InspectionPreviewController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('history', 'history')->name('history');
        Route::get('history/{previewId}', 'detail')->whereNumber('previewId')->name('detail');
        Route::get('sample', 'sample')->middleware('throttle:12,1')->name('sample');
        Route::post('history/{previewId}/confirm', 'confirm')->whereNumber('previewId')->middleware('throttle:12,1')->name('confirm');
        Route::get('submissions/{submissionId}', 'submission')->whereNumber('submissionId')->name('submission');
        Route::get('report', 'report')->name('report');
        Route::get('template', 'template')->middleware('throttle:12,1')->name('template');
        Route::post('preview', 'preview')->middleware('throttle:12,1')->name('preview');
    });

Route::middleware(['web', 'auth', 'verified'])
    ->prefix('organizations/{organizationId}/inspection-publications')->whereNumber('organizationId')
    ->name('inspection-publications.')->controller(WeeklyInspectionPublicationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
    });

Route::middleware(['web', 'auth', 'verified'])
    ->get('organizations/{organizationId}/customers/{customerId}/portal/inspection-summaries', [WeeklyInspectionPublicationController::class, 'customer'])
    ->whereNumber(['organizationId', 'customerId'])->name('customer-inspection-summaries.index');
