<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\ReportingCalendar;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Actions\InspectionWorkbookTemplate;
use Modules\Inspections\Actions\PreviewInspectionWorkbook;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InspectionPreviewController
{
    private function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        Gate::authorize('previewInspectionUpload', $organization);

        return $organization;
    }

    public function show(Request $request): Response
    {
        $org = $this->organization($request);

        return Inertia::render('inspection-upload', [
            'organization' => $org->only('id', 'name'),
            'currentYear' => (int) now()->format('o'), 'currentWeek' => (int) now()->format('W'),
        ]);
    }

    public function template(Request $request, InspectionWorkbookTemplate $template): StreamedResponse
    {
        $organization = $this->organization($request);

        return response()->streamDownload(fn () => $template->write($organization, 'php://output'), 'pre-departure-inspection-v2.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function preview(Request $request, PreviewInspectionWorkbook $preview): JsonResponse
    {
        $org = $this->organization($request);
        $request->validate([
            'year' => ['required', 'integer', 'between:1,9999'],
            'week' => ['required', 'integer', 'between:1,53'], 'workbook' => ['required', 'file', 'extensions:xlsx', 'max:5120'],
        ]);
        $year = $request->integer('year');
        $week = $request->integer('week');
        if ($week > (new ReportingCalendar($year))->weekCount) {
            throw ValidationException::withMessages(['week' => "ISO reporting year {$year} has only 52 weeks."]);
        }
        $result = $preview->handle($request->file('workbook')->getPathname(), $org, $year, $week);

        return response()->json($result + ['canManageCatalog' => $result['unknownCode'] && Gate::allows('manageOperationalSites', $org)])
            ->header('Cache-Control', 'private, no-store');
    }
}
