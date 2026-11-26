<?php

use App\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [OrganizationController::class, 'index'])->name('dashboard');
    Route::put('active-organization/{organizationId}', [OrganizationController::class, 'activate'])
        ->whereNumber('organizationId')->name('organizations.activate');
    Route::get('organizations/{organizationId}/audit', [OrganizationController::class, 'audit'])
        ->whereNumber('organizationId')->name('organizations.audit');
});

require __DIR__.'/settings.php';
