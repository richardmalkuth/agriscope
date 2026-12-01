<?php

use Illuminate\Support\Facades\Route;
use Modules\CustomerFeedback\Http\Controllers\PortalFeedbackController;
use Modules\CustomerFeedback\Http\Controllers\StaffFeedbackController;

Route::middleware(['web', 'auth', 'verified'])->prefix('organizations/{organizationId}')->where(['organizationId' => '[0-9]+'])->group(function () {
    Route::prefix('customers/{customerId}/portal/feedback')->where(['customerId' => '[0-9]+'])->name('portal-feedback.')->controller(PortalFeedbackController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{feedbackId}', 'show')->whereNumber('feedbackId')->name('show');
    });
    Route::prefix('customer-feedback')->name('staff-feedback.')->controller(StaffFeedbackController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{feedbackId}', 'show')->whereNumber('feedbackId')->name('show');
        Route::post('{feedbackId}/response', 'respond')->whereNumber('feedbackId')->name('respond');
    });
});
