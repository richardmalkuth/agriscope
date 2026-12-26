<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\InspectionCatalog;
use App\Actions\IssuedDemoWorkbook;
use App\Actions\WorkbookImportHistory;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inspections\Actions\ConfirmInspectionPreview;
use Modules\Inspections\Actions\InspectionDemoWorkbook;
use Modules\Inspections\Actions\InspectionReport;
use Modules\Inspections\Actions\InspectionUploadWindow;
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
            'demo' => $org->isPublicDemo(),
            'hasDailyDemoUploadLimit' => $request->user()->isPublicDemoParticipant($org),
            'canDownloadSample' => $org->isPublicDemo() || $request->user()->hasSystemAccess(),
            'weeks' => InspectionUploadWindow::weeks($request->user()),
        ]);
    }

    /** @return array{int,int} */
    private function selection(Request $request): array
    {
        $current = now(InspectionUploadWindow::TIMEZONE);
        $request->validate(['year' => ['required_with:week', 'integer', 'between:1,9999'], 'week' => ['required_with:year', 'integer', 'between:1,53']]);
        $year = $request->integer('year', (int) $current->format('o'));
        $week = $request->integer('week', (int) $current->format('W'));
        InspectionUploadWindow::ensureOpen($request->user(), $year, $week);

        return [$year, $week];
    }

    private function workbookFilename(string $prefix): string
    {
        $timestamp = now('UTC')->format('Y-m-d_H-i-s');

        return sprintf('%s_%s.xlsx', $prefix, $timestamp);
    }

    public function template(Request $request, InspectionWorkbookTemplate $template): StreamedResponse
    {
        $organization = $this->organization($request);
        abort_if($organization->isPublicDemo(), 404);

        [$year, $week] = $this->selection($request);

        return response()->streamDownload(fn () => $template->write($organization, 'php://output', $year, $week), $this->workbookFilename('pre-departure-inspection-v2'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sample(Request $request, InspectionWorkbookTemplate $template): StreamedResponse
    {
        $org = $this->organization($request);
        abort_unless($org->isPublicDemo() || $request->user()->hasSystemAccess(), 404);
        [$year, $week] = $this->selection($request);
        abort_if(InspectionDemoWorkbook::handCounts(InspectionCatalog::options($org)) === [], 422, 'An enabled Class A product is required for the sample workbook.');
        $codes = InspectionDemoWorkbook::sampleCodes($org, $year, $week);

        $file = tmpfile();
        abort_if($file === false, 500, 'Unable to prepare the workbook.');
        try {
            $path = stream_get_meta_data($file)['uri'] ?? null;
            abort_if($path === null, 500, 'Unable to prepare the workbook.');
            $template->write($org, $path, $year, $week, $codes);
            IssuedDemoWorkbook::record($org, $request->user(), 'inspection', $path);
        } catch (\Throwable $exception) {
            fclose($file);
            throw $exception;
        }

        return response()->streamDownload(static function () use ($file): void {
            try {
                rewind($file);
                fpassthru($file);
            } finally {
                fclose($file);
            }
        }, $this->workbookFilename('sample-inspection'), ['Cache-Control' => 'private, no-store', 'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function confirm(Request $request, int $organizationId, int $previewId, ConfirmInspectionPreview $confirm): RedirectResponse
    {
        $organization = $this->organization($request);
        try {
            $id = $confirm->handle($organization, $request->user(), $previewId);
        } catch (ValidationException $exception) {
            WorkbookImportHistory::confirmationRejected($organization, $request->user(), 'inspection', $previewId, $exception);
            throw $exception;
        }

        return to_route('inspection-upload.submission', [$organizationId, $id])->with('notice', 'Inspection confirmed. The sampled boxes are now included in the farm report.');
    }

    public function report(Request $request, int $organizationId, InspectionReport $report): Response
    {
        $org = $request->attributes->get('activeOrganization');

        $data = $report->data($org, $request, true);
        $actor = $request->user();

        return Inertia::render('inspection-report', ['organizationId' => $organizationId, 'report' => $data,
            'canRaiseIssue' => InspectionUploadWindow::isClosed($data['week']) && ($actor->hasSystemAccess() || $actor->can('inspection.manage-tasks'))]);
    }

    public function submission(Request $request, int $organizationId, int $submissionId): Response
    {
        $record = DB::table('inspection_submissions')->where('organization_id', $organizationId)->where('id', $submissionId)->firstOrFail();

        return Inertia::render('inspection-submission', ['organizationId' => $organizationId, 'filename' => $record->filename, 'week' => $record->reporting_week,
            'boxes' => DB::table('inspection_boxes')->where('organization_id', $organizationId)->where('submission_id', $submissionId)->orderBy('id')->pluck('sample')->map(fn ($box) => json_decode($box, true, flags: JSON_THROW_ON_ERROR))]);
    }

    private function previews(Organization $organization, Request $request): Builder
    {
        return DB::table('inspection_previews')->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)->where('created_at', '>', now()->subDays(90));
    }

    public function history(Request $request): Response
    {
        $org = $this->organization($request);

        return Inertia::render('inspection-preview-history', [
            'organization' => $org->only('id', 'name'),
            'rows' => $this->previews($org, $request)->orderByDesc('id')
                ->simplePaginate(25, ['id', 'filename', 'created_at', 'iso_year', 'iso_week', 'ready', 'samples']),
        ]);
    }

    public function detail(Request $request, int $organizationId, int $previewId): Response
    {
        $org = $this->organization($request);
        $record = $this->previews($org, $request)->where('id', $previewId)->firstOrFail();
        $record->boxes = json_decode($record->validated_boxes ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        $record->submissionId = DB::table('inspection_submissions')->where('organization_id', $org->id)->where('preview_id', $previewId)->value('id');
        unset($record->validated_boxes);
        $record->errors = json_decode($record->errors, true, flags: JSON_THROW_ON_ERROR);

        return Inertia::render('inspection-preview-detail', [
            'organization' => $org->only('id', 'name'),
            'preview' => $record,
        ]);
    }

    public function preview(Request $request, PreviewInspectionWorkbook $preview): JsonResponse
    {
        $org = $this->organization($request);

        return WorkbookImportHistory::track($org, $request->user(), 'inspection', $request->file('workbook'),
            function (?int $runId, float $started) use ($request, $preview, $org): JsonResponse {
                $request->validate([
                    'workbook' => ['required', 'file', 'extensions:xlsx', 'max:5120'],
                ]);
                $user = $request->user();
                $openWeeks = InspectionUploadWindow::weeks($user);
                $reportingWeek = $openWeeks[0];
                [$year, $week] = array_map('intval', explode('-W', $reportingWeek));
                $file = $request->file('workbook');
                $fileError = null;
                $detectedWeek = null;
                try {
                    $reportingWeek = $detectedWeek = $preview->inferWeek($file->getPathname(), $openWeeks);
                    [$year, $week] = array_map('intval', explode('-W', $reportingWeek));
                    InspectionUploadWindow::ensureOpen($user, $year, $week);
                    $result = $preview->handle($file->getPathname(), $org, $year, $week);
                } catch (ValidationException $exception) {
                    $fileError = $exception;
                    $result = ['ready' => false, 'boxes' => [], 'samples' => 0, 'unknownCode' => false, 'errors' => array_map(
                        fn (string $reason): array => ['row' => 0, 'field' => 'Workbook', 'reason' => $reason],
                        array_merge(...array_values($exception->errors()))
                    )];
                }
                $id = DB::table('inspection_previews')->insertGetId([
                    'organization_id' => $org->id, 'user_id' => $request->user()->id, 'created_at' => now(),
                    'iso_year' => $year, 'iso_week' => $week, 'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'validated_boxes' => $result['ready'] ? json_encode($result['boxes'], JSON_THROW_ON_ERROR) : null,
                    'ready' => $result['ready'], 'samples' => $result['samples'], 'errors' => json_encode($result['errors'], JSON_THROW_ON_ERROR),
                ]);
                WorkbookImportHistory::finishPreview($runId, $started, $detectedWeek, $result['samples'], array_column($result['errors'], 'reason'), $id);
                if ($fileError !== null) {
                    throw $fileError;
                }

                $result['farms'] = count(array_unique(array_column($result['boxes'], 'farm_id')));
                $result['customers'] = count(array_unique(array_column($result['boxes'], 'consignee')));
                $result['products'] = count(array_unique(array_column($result['boxes'], 'selection')));
                unset($result['boxes']);

                return response()->json($result + ['previewId' => $id, 'reportingWeek' => $reportingWeek, 'canManageCatalog' => $result['unknownCode'] && Gate::allows('manageOperationalSites', $org)])
                    ->header('Cache-Control', 'private, no-store');
            });
    }
}
