<?php

namespace Modules\Production\Http\Controllers;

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
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Production\Actions\ProductionQuantity;
use Modules\Production\Actions\SaveWeeklyProduction;
use Modules\Production\Actions\WeeklyProductionWorkbook;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WeeklyProductionImportController
{
    public function show(Request $request, int $organizationId): Response
    {
        $organization = $this->organization($request, $organizationId);
        $kind = $this->kind($request);
        $draft = $request->session()->get($this->draftKey($request, $organization, $kind));
        if ($request->query('preview') !== ($draft['token'] ?? null)) {
            $draft = null;
        }

        return Inertia::render('weekly-production-import', [
            'organizationId' => $organizationId, 'kind' => $kind->value,
            'weeks' => WeeklyWorkbookWindow::weeks($request->user()),
            'canDownloadSample' => $organization->isPublicDemo(),
            'draft' => $draft,
        ]);
    }

    public function download(Request $request, WeeklyProductionWorkbook $workbook, int $organizationId): StreamedResponse
    {
        $organization = $this->organization($request, $organizationId);
        $kind = $this->kind($request);
        $sample = $request->boolean('sample');
        abort_unless($sample === $organization->isPublicDemo(), 404);
        $week = $this->week($request, $kind);
        $file = tmpfile();
        abort_if($file === false, 500, 'Unable to prepare the workbook.');
        try {
            $path = stream_get_meta_data($file)['uri'] ?? null;
            abort_if($path === null, 500, 'Unable to prepare the workbook.');
            $workbook->write($organization, $week, $sample, $path, $kind);
        } catch (\Throwable $exception) {
            fclose($file);
            throw $exception;
        }

        $prefix = $kind === ProductionQuantity::Estimate ? 'production-estimate' : 'production';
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

    public function preview(Request $request, WeeklyProductionWorkbook $workbook, SaveWeeklyProduction $production, int $organizationId): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $kind = $this->kind($request);
        $requestedWeek = $request->input('week');
        $weekLabel = is_string($requestedWeek) && preg_match('/^\d{4}-W\d{2}$/D', $requestedWeek) ? $requestedWeek : null;

        return WorkbookImportHistory::track($organization, $request->user(), $kind->workflow(), $request->file('workbook'),
            function (?int $runId, float $started) use ($request, $workbook, $production, $organization, $organizationId, $kind): RedirectResponse {
                $weekKey = $this->week($request, $kind);
                $request->validate(['workbook' => ['required', 'file', 'extensions:xlsx', 'max:5120']]);
                $file = $request->file('workbook');
                abort_unless($file instanceof UploadedFile, 422);
                $quantities = $workbook->read($organization, $weekKey, $file->getPathname(), $kind);
                [$year, $week] = array_map('intval', explode('-W', $weekKey));
                $groups = DB::transaction(function () use ($organization, $production, $quantities, $year, $week, $kind): array {
                    $farms = $organization->operationalSites()->whereKey(array_keys($quantities))->pluck('name', 'id');
                    $groups = [];
                    foreach ($quantities as $farmId => $boxes) {
                        $changes = $production->preview($organization, $farmId, $year, $week, $boxes, $kind);
                        if ($changes !== []) {
                            $groups[] = ['farmId' => $farmId, 'farm' => $farms[$farmId], 'changes' => $changes];
                        }
                    }

                    return $groups;
                }, attempts: 3);
                if ($groups === []) {
                    throw ValidationException::withMessages(['workbook' => 'Enter at least one new or changed quantity. Blank quantities preserve recorded values.']);
                }

                $token = (string) Str::uuid();
                $request->session()->put($this->draftKey($request, $organization, $kind), ['token' => $token, 'week' => $weekKey, 'groups' => $groups, 'runId' => $runId]);
                WorkbookImportHistory::finishPreview($runId, $started, $weekKey, array_sum(array_map(fn (array $group): int => count($group['changes']), $groups)));

                return to_route('production.workbook.show', ['organizationId' => $organizationId, 'preview' => $token, 'kind' => $kind->value]);
            }, $weekLabel);
    }

    public function confirm(Request $request, SaveWeeklyProduction $production, int $organizationId, string $token): RedirectResponse
    {
        $organization = $this->organization($request, $organizationId);
        $kind = $this->kind($request);
        $key = $this->draftKey($request, $organization, $kind);
        $draft = $request->session()->get($key);
        abort_unless($draft !== null && $token === $draft['token'], 404);
        try {
            if (! $this->allowsWeek($request, $draft['week'], $kind)) {
                throw ValidationException::withMessages(['week' => 'This reporting week is no longer open for uploads.']);
            }
            [$year, $week] = array_map('intval', explode('-W', $draft['week']));
            $actor = $request->user();
            DB::transaction(function () use ($production, $organization, $draft, $actor, $year, $week, $kind): void {
                foreach ($draft['groups'] as $group) {
                    $production->confirm($organization, $actor->id, $group['farmId'], $year, $week, $group['changes'], $kind);
                }
                WorkbookImportHistory::confirmed($organization, $actor, $kind->workflow(), $draft['runId'] ?? null);
            }, attempts: 3);
        } catch (ValidationException $exception) {
            WorkbookImportHistory::confirmationRejected($organization, $request->user(), $kind->workflow(), $draft['runId'] ?? null, $exception);
            throw $exception;
        }
        $request->session()->forget($key);

        return to_route('production.report.show', ['organizationId' => $organizationId, 'year' => $year, 'week' => $week]);
    }

    private function kind(Request $request): ProductionQuantity
    {
        $input = $request->validate(['kind' => ['sometimes', 'required', Rule::enum(ProductionQuantity::class)]]);

        return ProductionQuantity::from($input['kind'] ?? ProductionQuantity::Actual->value);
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

        return $request->user()->hasSystemAccess()
            || $key >= now(WeeklyWorkbookWindow::TIMEZONE)->format('o-\WW');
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
        $prefix = $kind === ProductionQuantity::Estimate ? 'weekly_production_estimate_workbook' : 'weekly_production_workbook';

        return $prefix.'.'.$request->user()->id.'.'.$organization->id;
    }
}
