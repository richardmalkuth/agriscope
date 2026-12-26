<?php

namespace Modules\Production\Http\Controllers;

use App\Actions\IssuedDemoWorkbook;
use App\Actions\ReportingCalendar;
use App\Actions\WeeklyWorkbookWindow;
use App\Actions\WorkbookImportHistory;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Production\Actions\ActualProductionWorkbook;
use Modules\Production\Actions\ProductionBatches;
use Modules\Production\Actions\ProductionQuantity;
use Modules\Production\Actions\SaveWeeklyProduction;
use Modules\Production\Actions\WeeklyProductionWorkbook;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WeeklyProductionImportController
{
    public function __construct(private ActualProductionWorkbook $actual, private ProductionBatches $batches) {}

    public function show(Request $request, int $organizationId, string $kind): Response
    {
        $organization = $this->organization($request, $organizationId);
        $quantity = ProductionQuantity::from($kind);
        $draft = $request->session()->get($this->draftKey($request, $organization, $quantity));
        if ($request->query('preview') !== ($draft['token'] ?? null)) {
            $draft = null;
        }
        $selectedWeek = $request->query('week');
        $weeks = $quantity === ProductionQuantity::Estimate
            ? WeeklyWorkbookWindow::estimateWeeks($request->user())
            : WeeklyWorkbookWindow::weeks($request->user());
        $selectedWeek = is_string($selectedWeek) && preg_match('/^\d{4}-W\d{2}$/D', $selectedWeek) && $this->allowsWeek($request, $selectedWeek, $quantity)
            ? $selectedWeek
            : null;
        if ($selectedWeek !== null && ! in_array($selectedWeek, $weeks, true)) {
            $weeks[] = $selectedWeek;
        }

        unset($draft['lines']);

        return Inertia::render('weekly-production-import', [
            'organizationId' => $organizationId, 'kind' => $quantity->value,
            'weeks' => $weeks,
            'selectedWeek' => $selectedWeek,
            'canDownloadSample' => $organization->isPublicDemo(),
            'hasDailyDemoUploadLimit' => $request->user()->isPublicDemoParticipant($organization),
            'downloadError' => $request->session()->get('sampleDownloadError'),
            'draft' => $draft,
        ]);
    }

    public function download(Request $request, WeeklyProductionWorkbook $workbook, int $organizationId, string $kind): StreamedResponse|RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $quantity = ProductionQuantity::from($kind);
        $sample = $request->boolean('sample');
        abort_unless($sample === $organization->isPublicDemo(), 404);
        $week = $this->week($request, $quantity);
        $file = tmpfile();
        abort_if($file === false, 500, 'Unable to prepare the workbook.');
        try {
            $path = stream_get_meta_data($file)['uri'] ?? null;
            abort_if($path === null, 500, 'Unable to prepare the workbook.');
            if ($quantity === ProductionQuantity::Actual) {
                $this->actual->write($organization, $week, $sample, $path);
            } else {
                $workbook->write($organization, $week, $sample, $path);
            }
            if ($sample) {
                IssuedDemoWorkbook::record($organization, $request->user(), $quantity->workflow(), $path);
            }
        } catch (ValidationException $exception) {
            fclose($file);
            $message = $exception->errors()['sample'][0] ?? $exception->errors()['workbook'][0] ?? null;
            if ($message !== null && ! $request->wantsJson()) {
                return to_route('production.upload.show', ['organizationId' => $organizationId, 'kind' => $kind, 'week' => $week])
                    ->with('sampleDownloadError', $message);
            }

            throw $exception;
        } catch (\Throwable $exception) {
            fclose($file);
            throw $exception;
        }

        $prefix = $quantity === ProductionQuantity::Estimate ? 'production-estimate' : 'production';
        $name = $prefix.($sample ? '-sample-' : '-template-').$week.'_'.now('UTC')->format('Y-m-d_H-i-s').'.xlsx';

        return response()->streamDownload(static function () use ($file): void {
            try {
                rewind($file);
                fpassthru($file);
            } finally {
                fclose($file);
            }
        }, $name, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(Request $request, WeeklyProductionWorkbook $workbook, SaveWeeklyProduction $production, int $organizationId, string $kind): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $quantity = ProductionQuantity::from($kind);
        $requestedWeek = $request->input('week');
        $weekLabel = is_string($requestedWeek) && preg_match('/^\d{4}-W\d{2}$/D', $requestedWeek) ? $requestedWeek : null;

        return WorkbookImportHistory::track($organization, $request->user(), $quantity->workflow(), $request->file('workbook'),
            function (?int $runId, float $started) use ($request, $workbook, $production, $organization, $organizationId, $quantity): RedirectResponse {
                $weekKey = $this->week($request, $quantity);
                $request->validate(['workbook' => ['required', 'file', 'extensions:xlsx', 'max:5120']]);
                $file = $request->file('workbook');
                abort_unless($file instanceof UploadedFile, 422);
                $lines = [];
                if ($quantity === ProductionQuantity::Actual) {
                    $lines = $this->actual->read($organization, $weekKey, $file->getPathname());
                    $groups = $this->batches->preview($organization, $weekKey, $lines);
                } else {
                    $quantities = $workbook->read($organization, $weekKey, $file->getPathname());
                    [$year, $week] = array_map('intval', explode('-W', $weekKey));
                    $groups = DB::transaction(function () use ($organization, $production, $quantities, $year, $week, $quantity): array {
                        $farms = $organization->operationalSites()->whereKey(array_keys($quantities))->pluck('name', 'id');
                        $groups = [];
                        foreach ($quantities as $farmId => $boxes) {
                            $changes = $production->preview($organization, $farmId, $year, $week, $boxes, $quantity);
                            if ($changes !== []) {
                                $groups[] = ['farmId' => $farmId, 'farm' => $farms[$farmId], 'changes' => $changes];
                            }
                        }

                        return $groups;
                    }, attempts: 3);
                    if ($groups === []) {
                        throw ValidationException::withMessages(['workbook' => 'Enter at least one new or changed quantity. Blank quantities preserve recorded values.']);
                    }
                }
                $token = (string) Str::uuid();
                $request->session()->put($this->draftKey($request, $organization, $quantity), ['token' => $token, 'week' => $weekKey, 'groups' => $groups, 'lines' => $lines, 'runId' => $runId]);
                WorkbookImportHistory::finishPreview($runId, $started, $weekKey, array_sum(array_map(fn (array $group): int => count($group['changes']), $groups)));

                return to_route('production.upload.show', ['organizationId' => $organizationId, 'kind' => $quantity->value, 'preview' => $token]);
            }, $weekLabel);
    }

    public function confirm(Request $request, SaveWeeklyProduction $production, int $organizationId, string $kind, string $token): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $quantity = ProductionQuantity::from($kind);
        $key = $this->draftKey($request, $organization, $quantity);
        $draft = $request->session()->get($key);
        abort_unless($draft !== null && $token === $draft['token'], 404);
        try {
            if (! $this->allowsWeek($request, $draft['week'], $quantity)) {
                throw ValidationException::withMessages(['week' => 'This reporting week is no longer open for uploads.']);
            }
            [$year, $week] = array_map('intval', explode('-W', $draft['week']));
            $actor = $request->user();
            DB::transaction(function () use ($production, $organization, $draft, $actor, $year, $week, $quantity): void {
                if ($quantity === ProductionQuantity::Actual) {
                    $this->batches->confirm($organization, $actor->id, $draft['week'], $draft['lines'], $draft['groups'], $draft['runId']);
                } else {
                    foreach ($draft['groups'] as $group) {
                        $production->confirm($organization, $actor->id, $group['farmId'], $year, $week, $group['changes'], $quantity);
                    }
                }
                WorkbookImportHistory::confirmed($organization, $actor, $quantity->workflow(), $draft['runId'] ?? null);
            }, attempts: 3);
        } catch (ValidationException $exception) {
            WorkbookImportHistory::confirmationRejected($organization, $request->user(), $quantity->workflow(), $draft['runId'] ?? null, $exception);
            throw $exception;
        }
        $request->session()->forget($key);

        return to_route('production.report.show', ['organizationId' => $organizationId, 'year' => $year, 'week' => $week])->with('notice', ($quantity === ProductionQuantity::Actual ? count($draft['groups']).' production batches' : 'Weekly estimates').' confirmed for '.$draft['week'].'.');
    }

    private function week(Request $request, ProductionQuantity $kind): string
    {
        $week = $request->validate(['week' => ['required', 'string', 'regex:/^[0-9]{4}-W[0-9]{2}$/D']])['week'];
        if (! $this->allowsWeek($request, $week, $kind)) {
            throw ValidationException::withMessages(['week' => 'This reporting week is not open for uploads in Asia/Manila.']);
        }

        return $week;
    }

    private function allowsWeek(Request $request, string $key, ProductionQuantity $kind): bool
    {
        if ($kind === ProductionQuantity::Actual) {
            return in_array($key, WeeklyWorkbookWindow::weeks($request->user()), true);
        }
        [$year, $week] = array_map('intval', explode('-W', $key));
        if ($year < 1 || $week < 1 || $week > (new ReportingCalendar($year))->weekCount) {
            return false;
        }

        return in_array($key, WeeklyWorkbookWindow::estimateWeeks($request->user()), true);
    }

    private function organization(Request $request, int $organizationId): Organization
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        Gate::authorize('enterWeeklyProduction', $organization);

        return $organization;
    }

    private function draftKey(Request $request, Organization $organization, ProductionQuantity $kind): string
    {
        $prefix = $kind === ProductionQuantity::Estimate ? 'weekly_production_estimate_workbook' : 'production_receipts_v1';

        return $prefix.'.'.$request->user()->id.'.'.$organization->id;
    }
}
