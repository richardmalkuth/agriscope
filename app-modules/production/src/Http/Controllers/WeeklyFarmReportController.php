<?php

namespace Modules\Production\Http\Controllers;

use App\Actions\ReportingCalendar;
use App\Actions\VerifySensitiveActionCode;
use App\Actions\WeeklyWorkbookWindow;
use App\Models\HelpArticleVersion;
use App\Models\OperationalSite;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Production\Actions\ProductionBatches;
use Modules\Production\Actions\ProductionQuantity;
use Modules\Production\Actions\SaveWeeklyProduction;
use Modules\Production\Actions\WeeklyProductionQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WeeklyFarmReportController
{
    private const INCOMPLETE = 'case when (r.produced_boxes is null) <> (r.estimated_boxes is null) then 1 else 0 end';

    private function organization(Request $request, int $organizationId): Organization
    {
        $org = $request->attributes->get('activeOrganization');
        abort_unless($org instanceof Organization && $org->id === $organizationId, 404);
        Gate::authorize('viewProductionHistory', $org);

        return $org;
    }

    /** @return array{farm:OperationalSite,year:int,week:int,start:string,end:string} */
    private function selection(Request $request, Organization $org): array
    {
        $request->validate(['farm_id' => ['required', 'integer', 'min:1'], 'year' => ['required', 'integer', 'between:1,9999'], 'week' => ['required', 'integer', 'between:1,53']]);
        $year = $request->integer('year');
        $week = $request->integer('week');
        $calendar = new ReportingCalendar($year);
        if ($week > $calendar->weekCount) {
            throw ValidationException::withMessages(['week' => "Year {$year} has {$calendar->weekCount} weeks."]);
        }
        $farm = $org->operationalSites()->withTrashed()->whereRelation('type', 'name', 'Farm')->findOrFail($request->integer('farm_id'), ['id', 'code', 'name', OperationalSite::DELETED_AT]);
        $range = $calendar->week($week);

        return ['farm' => $farm, 'year' => $year, 'week' => $week, 'start' => $range->start->format('Y-m-d'), 'end' => $range->lastDay()->format('Y-m-d')];
    }

    /** @return Collection<int,\stdClass> */
    private function rows(Organization $org, int $year, int $week, int $farmId): Collection
    {
        return WeeklyProductionQuery::forYear($org, $year)->where('r.iso_week', $week)->where('r.farm_id', $farmId)
            ->orderBy('s.brand')->orderBy('r.grade')
            ->select('s.brand', 's.id', 'r.grade')->selectRaw('s.enabled and s.grade = r.grade as editable')->selectRaw("s.pack_type || ' ' || s.packs_per_box || ' / ' || cast(s.nominal_box_weight_kg as text) || ' kg' as pack")->selectRaw('cast(r.produced_boxes as text) as boxes, cast(sum(r.produced_boxes) over () as text) as total')
            ->selectRaw('cast(r.estimated_boxes as text) as estimate, cast(sum(r.estimated_boxes) over () as text) as estimated_total')
            ->selectRaw('cast(r.produced_boxes - r.estimated_boxes as text) as variance, cast(sum(r.produced_boxes) over () - sum(r.estimated_boxes) over () as text) as total_variance')
            ->selectRaw('sum('.self::INCOMPLETE.') over () as incomplete')->get();
    }

    public function show(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        $selection = $request->validate([
            'year' => ['nullable', 'integer', 'between:1,9999'],
            'week' => ['nullable', 'integer', 'between:1,53'],
            'period' => ['nullable', 'integer', 'between:1,13'],
            'quarter' => ['nullable', 'integer', 'between:1,4'],
            'farm_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $today = now(WeeklyWorkbookWindow::TIMEZONE);
        $year = $request->integer('year') ?: (int) $today->format('o');
        $week = $request->integer('week') ?: null;
        $period = $request->integer('period') ?: null;
        $quarter = $request->integer('quarter') ?: null;
        $farmId = $request->integer('farm_id') ?: null;
        $calendar = new ReportingCalendar($year);
        if ($selection === []) {
            $week = (int) $today->format('W');
        }
        if ($week !== null && $week > $calendar->weekCount) {
            throw ValidationException::withMessages(['week' => "Year {$year} has {$calendar->weekCount} weeks."]);
        }
        if ($week !== null) {
            $period ??= $calendar->periodForWeek($week);
        }
        if ($period !== null) {
            $quarter ??= $calendar->quarterForPeriod($period);
        }

        $farms = $org->operationalSites()->withTrashed()->whereRelation('type', 'name', 'Farm')
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'code', OperationalSite::DELETED_AT]);
        $farm = $farmId === null ? null : $farms->find($farmId);
        if ($farmId !== null && $farm === null) {
            abort_unless($request->routeIs('production.history'), 404);
            throw ValidationException::withMessages(['farm_id' => 'Select a farm in the active organization.']);
        }

        $query = WeeklyProductionQuery::forYear($org, $year);
        $query->when($farmId !== null, fn ($query) => $query->where('r.farm_id', $farmId));
        $query->when($week !== null, fn ($query) => $query->where('r.iso_week', $week));
        if ($period !== null) {
            $query->whereIn('r.iso_week', $calendar->weeksInPeriod($period));
        }
        if ($quarter !== null) {
            $query->whereIn('r.iso_week', array_merge(...array_map($calendar->weeksInPeriod(...), $calendar->periodsInQuarter($quarter))));
        }

        $report = null;
        $summary = null;
        $weekMatchesFilters = $week !== null
            && $calendar->periodForWeek($week) === $period
            && $calendar->quarterForPeriod($period) === $quarter;
        if ($farm !== null && $week !== null && $weekMatchesFilters) {
            $range = $calendar->week($week);
            $rows = $this->rows($org, $year, $week, $farm->id);
            foreach ($rows as $row) {
                $row->editable = (bool) $row->editable;
            }
            $total = $rows->first()->total ?? null;
            $estimatedTotal = $rows->first()->estimated_total ?? null;
            $incomplete = $rows->first()->incomplete ?? 0;
            $batches = ProductionBatches::items($org, $farm->id, $year, $week)->join('users as uploader', 'uploader.id', '=', 'b.created_by')->orderByDesc('b.production_date')->orderBy('b.batch_delivery_receipt_number')->orderBy('i.id')
                ->simplePaginate(50, ['i.id', 'b.created_at as uploaded', 'uploader.name as uploader', 'uploader.id as actor', 'a.product_specification_id as product', 'b.production_date as date', 'b.batch_delivery_receipt_number as receipt', 'p.code as facility', 'c.name as customer', 'm.name as market', 'i.quantity'], 'batch_page')->withQueryString();
            $edits = DB::table('production_batch_edits as e')->join('users as editor', 'editor.id', '=', 'e.user_id')
                ->where('e.organization_id', $org->id)->whereIn('e.item_id', array_column($batches->items(), 'id'))->orderByDesc('e.id')
                ->get(['e.item_id', 'editor.name as editor', 'e.user_id as actor', 'e.previous_boxes', 'e.new_boxes', 'e.created_at'])->groupBy('item_id');
            $private = $request->user()->isPublicDemoParticipant($org);
            foreach ($batches->items() as $batch) {
                if ($private) {
                    $batch->uploader = $batch->actor === $request->user()->id ? 'You' : 'Demo team';
                }
                unset($batch->actor);
                $batch->history = $edits->get($batch->id, collect())->values();
                foreach ($batch->history as $edit) {
                    if ($private) {
                        $edit->editor = $edit->actor === $request->user()->id ? 'You' : 'Demo team';
                    }
                    unset($edit->actor);
                }
            }
            $report = ['batches' => $batches->items(), 'previousBatchPage' => $batches->previousPageUrl(), 'nextBatchPage' => $batches->nextPageUrl(),
                'farm' => $farm, 'year' => $year, 'week' => $week, 'rows' => $rows, 'total' => $total,
                'start' => $range->start->format('Y-m-d'), 'end' => $range->lastDay()->format('Y-m-d'),
            ];
        } else {
            $total = (clone $query)->selectRaw('cast(sum(r.produced_boxes) as text) as boxes')->value('boxes');
            $estimatedTotal = (clone $query)->selectRaw('cast(sum(r.estimated_boxes) as text) as boxes')->value('boxes');
            $incomplete = (clone $query)->selectRaw('sum('.self::INCOMPLETE.') as incomplete')->value('incomplete') ?? 0;
            $query->select('r.farm_id', 'f.name as farm', 'f.code as farm_code')
                ->selectRaw('cast(sum(r.produced_boxes) as text) as boxes')
                ->selectRaw('cast(sum(r.estimated_boxes) as text) as estimate, sum('.self::INCOMPLETE.') as incomplete')
                ->groupBy('r.farm_id', 'f.name', 'f.code')->orderBy('f.name')->orderBy('r.farm_id');
            if ($farm !== null) {
                $query->addSelect('r.iso_week')->groupBy('r.iso_week')->orderByDesc('r.iso_week');
            }
            $summary = $query->simplePaginate(25)->withQueryString();
        }

        return Inertia::render('weekly-farm-report', [
            'organization' => $org->only('id', 'name'), 'farms' => $farms, 'report' => $report, 'summary' => $summary,
            'totalBoxes' => $total, 'estimatedTotal' => $estimatedTotal, 'incomplete' => (int) $incomplete,
            'filters' => ['year' => $year, 'week' => $week, 'period' => $period, 'quarter' => $quarter, 'farm_id' => $farmId],
            'weekCount' => $calendar->weekCount,
            'hasReportGuide' => Gate::allows('viewHelp', $org) && HelpArticleVersion::published(HelpArticleVersion::PRODUCTION_REPORT_GUIDE, 'staff')->exists(),
            'canExport' => Gate::allows('exportWeeklyProduction', $org),
            'canEditQuantities' => $report !== null && ! $report['farm']->trashed()
                && WeeklyWorkbookWindow::isCurrentWeek($report['year'], $report['week']) && Gate::allows('enterWeeklyProduction', $org),
            'requiresCode' => $request->user()->requiresSensitiveActionCode(), 'csrfToken' => $request->session()->token(),
        ]);
    }

    public function updateQuantity(Request $request, int $organizationId, SaveWeeklyProduction $production): RedirectResponse
    {
        $org = $this->organization($request, $organizationId);
        Gate::authorize('enterWeeklyProduction', $org);
        ['farm' => $farm, 'year' => $year, 'week' => $week] = $this->selection($request, $org);
        $quantityRules = ['nullable', 'regex:/^\d{1,15}$/D'];
        $input = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'grade' => ['required', 'string', 'max:20'],
            'batch_item_id' => ['nullable', 'integer', 'min:1'],
            'actual' => $quantityRules,
            'estimate' => $quantityRules,
            'before_actual' => ['present', 'nullable', 'regex:/^\d{1,19}$/D'],
            'before_estimate' => ['present', 'nullable', 'regex:/^\d{1,19}$/D'],
        ]);
        $productId = (int) $input['product_id'];
        abort_if($farm->trashed(), 404);
        if (! WeeklyWorkbookWindow::isCurrentWeek($year, $week)) {
            throw ValidationException::withMessages(['entries' => 'Only quantities for the current reporting week can be edited here.']);
        }

        DB::transaction(function () use ($request, $production, $org, $farm, $year, $week, $productId, $input): void {
            $actor = $request->user();
            if ($actor->isPublicDemoParticipant($org)) {
                DB::table('users')->where('id', $actor->id)->lockForUpdate()->first();
                if (DB::table('audit_events')->where('organization_id', $org->id)->where('user_id', $actor->id)
                    ->whereIn('action', ['production.estimate_confirmed', 'production.week_confirmed'])
                    ->where('details->source', 'farm_report')->where('occurred_at', '>', now()->subHour())->exists()) {
                    throw ValidationException::withMessages(['entries' => 'Demo accounts can save farm report quantity edits once per hour.']);
                }
            }
            abort_unless(WeeklyProductionQuery::forYear($org, $year)->where('r.iso_week', $week)->where('r.farm_id', $farm->id)
                ->where('s.id', $productId)->where('s.organization_id', $org->id)->where('s.enabled', true)
                ->where('r.grade', $input['grade'])->whereColumn('r.grade', 's.grade')->exists(), 404);

            if (isset($input['batch_item_id'])) {
                if (! isset($input['actual'],$input['before_actual']) || isset($input['estimate']) || $input['grade'] !== 'A') {
                    throw ValidationException::withMessages(['entries' => 'Enter the actual quantity for one batch item.']);
                }
                (new ProductionBatches)->edit($org, $actor->id, $farm->id, $year, $week, $productId, (int) $input['batch_item_id'], (int) $input['before_actual'], (int) $input['actual']);

                return;
            }
            if (isset($input['actual']) && DB::table('customer_product_specifications')->where('organization_id', $org->id)->exists()) {
                throw ValidationException::withMessages(['actual' => 'Edit actual boxes on the individual receipt line.']);
            }
            $updated = false;
            foreach ([ProductionQuantity::Estimate, ProductionQuantity::Actual] as $kind) {
                $quantity = $input[$kind->value] ?? null;
                if ($quantity === null) {
                    continue;
                }
                $changes = $production->preview($org, $farm->id, $year, $week, [$productId => (string) (int) $quantity], $kind);
                if (! WeeklyWorkbookWindow::isCurrentWeek($year, $week)) {
                    throw ValidationException::withMessages(['entries' => 'Only quantities for the current reporting week can be edited here.']);
                }
                if ($changes === []) {
                    continue;
                }
                $before = $input['before_'.$kind->value];
                if ($changes[0]['grade'] !== $input['grade'] || $changes[0]['before'] !== ($before === null ? null : (string) $before)) {
                    throw ValidationException::withMessages(['entries' => 'The saved quantity or product changed. Review the latest saved values before trying again.']);
                }
                $saved = (int) $changes[0]['before'];
                $difference = abs((int) $changes[0]['after'] - $saved);
                $limit = max(100, intdiv($saved, 2));
                if ($difference > $limit) {
                    $label = $kind === ProductionQuantity::Estimate ? 'Estimated boxes' : 'Actual boxes';
                    throw ValidationException::withMessages([$kind->value => "{$label} can change by up to {$limit} boxes from the saved value. You entered a change of {$difference} boxes."]);
                }
                $production->confirm($org, $actor->id, $farm->id, $year, $week, $changes, $kind, fromReport: true);
                $updated = true;
            }
            if (! $updated) {
                throw ValidationException::withMessages(['entries' => 'Enter a new actual or estimated quantity.']);
            }
        }, attempts: 3);

        return to_route('production.report.show', ['organizationId' => $organizationId, 'farm_id' => $farm->id, 'year' => $year, 'week' => $week])->with('notice', 'Production quantity saved. The weekly total is up to date.');
    }

    public function download(Request $request, int $organizationId, VerifySensitiveActionCode $verification): RedirectResponse|StreamedResponse
    {
        $org = $this->organization($request, $organizationId);
        Gate::authorize('exportWeeklyProduction', $org);
        $selection = $this->selection($request, $org);
        ['farm' => $farm,'year' => $year,'week' => $week] = $selection;
        $user = $request->user();
        if (! $verification->allows($user, $request->input('authenticator_code'))) {
            return to_route('production.report.show', ['organizationId' => $organizationId, 'farm_id' => $farm->id, 'year' => $year, 'week' => $week])
                ->withErrors(['authenticator_code' => 'Enter a fresh six-digit code from your authenticator.']);
        }
        $rows = $this->rows($org, $year, $week, $farm->id);
        DB::table('audit_events')->insert(['organization_id' => $org->id, 'user_id' => $user->id, 'action' => 'production.weekly_report_exported', 'occurred_at' => now(),
            'details' => json_encode(['farm_id' => $farm->id, 'year' => $year, 'week' => $week], JSON_THROW_ON_ERROR)]);
        $filename = sprintf('farm-%d-%04d-W%02d-production.csv', $farm->id, $year, $week);

        return response()->streamDownload(function () use ($org, $farm, $selection, $year, $week, $rows) {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                throw new \RuntimeException('Could not open report output.');
            }
            fputcsv($out, ['Organization', 'Farm code', 'Farm name', 'Year', 'Week', 'Week start', 'Week end', 'Row type', 'Brand', 'Pack', 'Grade', 'Produced boxes', 'Estimated boxes', 'Variance', 'Target attainment'], escape: '', eol: "\r\n");
            $context = [$this->csvText($org->name), $this->csvText($farm->code), $this->csvText($farm->name), $year, $week, $selection['start'], $selection['end']];
            foreach ($rows as $row) {
                fputcsv($out, [
                    ...$context, 'Item', $this->csvText($row->brand), $this->csvText($row->pack), $this->csvText($row->grade),
                    $row->boxes, $row->estimate, $row->variance, $this->csvAttainment($row->boxes, $row->estimate),
                ], escape: '', eol: "\r\n");
            }
            $first = $rows->first();
            $actual = $first->total ?? null;
            $estimate = $first->estimated_total ?? null;
            $incomplete = (int) ($first->incomplete ?? 0) > 0;
            fputcsv($out, [
                ...$context, 'Farm total', '', '', '', $actual, $estimate,
                $incomplete ? null : ($first->total_variance ?? null),
                $incomplete ? 'Incomplete' : $this->csvAttainment($actual, $estimate),
            ], escape: '', eol: "\r\n");
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function csvAttainment(?string $actual, ?string $estimate): string
    {
        if ($actual === null || $estimate === null) {
            return 'Incomplete';
        }
        if ($estimate === '0') {
            return 'No positive target';
        }

        return rtrim(rtrim(number_format((float) $actual / (float) $estimate * 100, 1, '.', ''), '0'), '.').'%';
    }

    private function csvText(string $value): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value;
    }
}
