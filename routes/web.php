<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\DirectoryArchiveController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\HelpGuideController;
use App\Http\Controllers\HelpRevisionController;
use App\Http\Controllers\IntegrationMonitorController;
use App\Http\Controllers\OperationalSiteController;
use App\Http\Controllers\OrganizationAccessRequestController;
use App\Http\Controllers\OrganizationAccessReviewController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OrganizationInvitationController;
use App\Http\Controllers\PlatformHelpController;
use App\Http\Controllers\PlatformOrganizationController;
use App\Http\Controllers\PlatformUserController;
use App\Http\Controllers\ProductCatalogController;
use App\Http\Middleware\RequireSystemAdministrator;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('organizations/{organizationId}/integration-monitor', IntegrationMonitorController::class)
        ->whereNumber('organizationId')->name('integration-monitor.index');
    Route::put('organizations/{organizationId}/{directory}/{recordId}/archive', DirectoryArchiveController::class)
        ->whereNumber(['organizationId', 'recordId'])->whereIn('directory', ['customers', 'growers', 'operational-sites'])->name('directory.archive');
    Route::get('organizations/{organizationId}/help', HelpCenterController::class)->whereNumber('organizationId')->name('help.index');
    Route::prefix('help/revisions')->name('help.revisions.')->controller(HelpRevisionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{versionId}/create', 'create')->whereNumber('versionId')->name('create');
        Route::post('{versionId}', 'store')->whereNumber('versionId')->name('store');
    });
    Route::get('organizations/{organizationId}/help/weekly-production-entry', [HelpGuideController::class, 'productionEntry'])->whereNumber('organizationId')->name('help.production-entry');
    Route::get('organizations/{organizationId}/help/weekly-farm-report', [HelpGuideController::class, 'productionReport'])->whereNumber('organizationId')->name('help.production-report');
    Route::get('organizations/{organizationId}/help/feedback-follow-up', [HelpGuideController::class, 'staff'])->whereNumber('organizationId')->name('help.staff');
    Route::get('organizations/{organizationId}/customers/{customerId}/help/delivery-feedback-and-tasks', [HelpGuideController::class, 'customer'])->whereNumber(['organizationId', 'customerId'])->name('help.customer');
    Route::middleware(RequireSystemAdministrator::class)->group(function () {
        Route::get('platform/help', [PlatformHelpController::class, 'index'])->name('platform.help.index');
        Route::post('platform/help/{versionId}/publish', [PlatformHelpController::class, 'publish'])->whereNumber('versionId')->name('platform.help.publish');
        Route::post('platform/help/{versionId}/decline', [PlatformHelpController::class, 'decline'])->whereNumber('versionId')->name('platform.help.decline');
        Route::get('platform/users', [PlatformUserController::class, 'index'])->name('platform.users.index');
        Route::delete('platform/users/{userId}', [PlatformUserController::class, 'disable'])->whereNumber('userId')->name('platform.users.disable');
        Route::put('platform/users/{userId}/enable', [PlatformUserController::class, 'enable'])->whereNumber('userId')->name('platform.users.enable');
        Route::get('platform/users/{userId}', [PlatformUserController::class, 'show'])->whereNumber('userId')->name('platform.users.show');
        Route::get('platform/organizations', [PlatformOrganizationController::class, 'index'])->name('platform.organizations.index');
        Route::inertia('platform/organizations/create', 'organization-create')->name('platform.organizations.create');
        Route::get('platform/organizations/{organizationId}/edit', [PlatformOrganizationController::class, 'edit'])->whereNumber('organizationId')->name('platform.organizations.edit');
        Route::put('platform/organizations/{organizationId}/workflows/{workflow}', [PlatformOrganizationController::class, 'updateWorkflow'])
            ->whereNumber('organizationId')->name('platform.organizations.updateWorkflow');
        Route::post('platform/organizations', [PlatformOrganizationController::class, 'store'])->name('platform.organizations.store');
    });
    Route::get('access-requests', [OrganizationAccessRequestController::class, 'index'])->name('access-requests.index');
    Route::post('invitations/{invitationId}/accept', [OrganizationInvitationController::class, 'accept'])->whereNumber('invitationId')->name('invitations.accept');
    Route::get('organizations/{organizationId}/change-requests/create', [OrganizationAccessRequestController::class, 'create'])->whereNumber('organizationId')->name('access-requests.create');
    Route::post('organizations/{organizationId}/change-requests', [OrganizationAccessRequestController::class, 'store'])->whereNumber('organizationId')->middleware('throttle:20,1')->name('access-requests.store');
    Route::prefix('organizations/{organizationId}/access-requests')->where(['organizationId' => '[0-9]+'])->group(function () {
        Route::get('/', [OrganizationAccessReviewController::class, 'index'])->name('access-reviews.index');
        Route::get('invitations/create', [OrganizationAccessReviewController::class, 'createInvitation'])->name('access-reviews.create');
        Route::post('invitations', [OrganizationAccessReviewController::class, 'invite'])->middleware('throttle:20,1')->name('access-reviews.invite');
        Route::delete('invitations/{invitationId}', [OrganizationAccessReviewController::class, 'revoke'])->whereNumber('invitationId')->name('access-reviews.revoke');
        Route::patch('{requestId}', [OrganizationAccessReviewController::class, 'decide'])->whereNumber('requestId')->name('access-reviews.decide');
    });
    Route::prefix('organizations/{organizationId}/customers')->where(['organizationId' => '[0-9]+'])->name('customers.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('create', [CustomerController::class, 'create'])->name('create');
        Route::get('{customerId}/edit', [CustomerController::class, 'edit'])->whereNumber('customerId')->name('edit');
        Route::patch('{customerId}', [CustomerController::class, 'update'])->whereNumber('customerId')->name('update');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::post('{customerId}/growers', [CustomerController::class, 'assignGrower'])->whereNumber('customerId')->name('growers.store');
        Route::delete('{customerId}/growers/{growerId}', [CustomerController::class, 'removeGrower'])->whereNumber(['customerId', 'growerId'])->name('growers.destroy');
        Route::post('{customerId}/contacts', [CustomerController::class, 'storeContact'])->whereNumber('customerId')->name('contacts.store');
        Route::prefix('{customerId}/portal')->whereNumber('customerId')->name('portal.')->controller(CustomerPortalController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('invitations/create', [OrganizationAccessReviewController::class, 'createInvitation'])->name('access-reviews.create');
            Route::post('invitations', 'invite')->middleware('throttle:20,1')->name('invite');
            Route::delete('invitations/{invitationId}', 'revoke')->whereNumber('invitationId')->name('revoke');
            Route::delete('members/{userId}', 'removeMember')->whereNumber('userId')->name('remove-member');
            Route::put('sites/{siteId}', 'publish')->whereNumber('siteId')->name('publish');
            Route::delete('sites/{siteId}', 'withdraw')->whereNumber('siteId')->name('withdraw');
        });
        Route::get('{customerId}', [CustomerController::class, 'show'])->whereNumber('customerId')->name('show');
    });
    Route::prefix('organizations/{organizationId}/growers')->where(['organizationId' => '[0-9]+'])->name('growers.')->controller(OperationalSiteController::class)->group(function () {
        Route::get('/', 'growers')->name('index');
        Route::get('create', 'createGrower')->name('create');
        Route::get('{growerId}', 'showGrower')->whereNumber('growerId')->name('show');
        Route::get('{growerId}/edit', 'editGrower')->whereNumber('growerId')->name('edit');
    });
    Route::prefix('organizations/{organizationId}/operational-sites')->where(['organizationId' => '[0-9]+'])->name('operational-sites.')->group(function () {
        Route::get('/', [OperationalSiteController::class, 'index'])->name('index');
        Route::get('create', [OperationalSiteController::class, 'create'])->name('create');
        Route::get('{operationalSiteId}/edit', [OperationalSiteController::class, 'edit'])->whereNumber('operationalSiteId')->name('edit');
        Route::post('/', [OperationalSiteController::class, 'store'])->name('store');
        Route::post('growers', [OperationalSiteController::class, 'storeGrower'])->name('growers.store');
        Route::patch('growers/{growerId}', [OperationalSiteController::class, 'updateGrower'])->whereNumber('growerId')->name('growers.update');
        Route::patch('{operationalSiteId}', [OperationalSiteController::class, 'update'])->whereNumber('operationalSiteId')->name('update');
        Route::put('{operationalSiteId}/assignments', [OperationalSiteController::class, 'saveAssignment'])->whereNumber('operationalSiteId')->name('assignments.save');
        Route::delete('{operationalSiteId}/assignments/{farmId}', [OperationalSiteController::class, 'removeAssignment'])->whereNumber(['operationalSiteId', 'farmId'])->name('assignments.remove');
        Route::get('{operationalSiteId}', [OperationalSiteController::class, 'show'])->whereNumber('operationalSiteId')->name('show');
    });
    Route::prefix('organizations/{organizationId}/product-catalog')->where(['organizationId' => '[0-9]+'])->name('product-catalog.')->controller(ProductCatalogController::class)->group(function () {
        Route::get('/', 'index')->name('index');
    });
    Route::get('dashboard', [OrganizationController::class, 'index'])->name('dashboard');
    Route::put('active-organization/{organizationId}', [OrganizationController::class, 'activate'])
        ->whereNumber('organizationId')->name('organizations.activate');
    Route::get('organizations/{organizationId}/audit', [OrganizationController::class, 'audit'])
        ->whereNumber('organizationId')->name('organizations.audit');
});

require __DIR__.'/settings.php';
