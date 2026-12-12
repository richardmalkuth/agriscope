<?php

namespace Modules\Production\Http\Controllers;

use App\Actions\ReportingCalendar;
use App\Actions\VerifySensitiveActionCode;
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
use Modules\Production\Actions\WeeklyProductionQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WeeklyFarmReportController
{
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
            throw ValidationException::withMessages(['week' => "ISO year {$year} has {$calendar->weekCount} weeks."]);
        }
        $farm = $org->operationalSites()->withTrashed()->whereRelation('type', 'name', 'Farm')->findOrFail($request->integer('farm_id'), ['id', 'code', 'name']);
        $range = $calendar->week($week);

        return ['farm' => $farm, 'year' => $year, 'week' => $week, 'start' => $range->start->format('Y-m-d'), 'end' => $range->lastDay()->format('Y-m-d')];
    }

    /** @return Collection<int,\stdClass> */
    private function rows(Organization $org, int $year, int $week, int $farmId): Collection
    {
        return WeeklyProductionQuery::forYear($org, $year)->where('r.iso_week', $week)->where('r.farm_id', $farmId)
            ->orderBy('s.brand')->orderBy('r.grade')
            ->select('s.brand', 's.id', 'r.grade')->selectRaw("s.pack_type || ' ' || s.packs_per_box || ' / ' || cast(s.nominal_box_weight_kg as text) || ' kg' as pack")->selectRaw('cast(r.produced_boxes as text) as boxes, cast(sum(r.produced_boxes) over () as text) as total')
            ->get();
    }

    public function show(Request $request, int $organizationId): Response
    {
        $org = $this->organization($request, $organizationId);
        $report = null;
        if ($request->hasAny(['farm_id', 'year', 'week'])) {
            $selection = $this->selection($request, $org);
            $rows = $this->rows($org, $selection['year'], $selection['week'], $selection['farm']->id);
            $report = [...$selection, 'rows' => $rows, 'total' => $rows->first()->total ?? null];
        }

        return Inertia::render('weekly-farm-report', [
            'organization' => $org->only('id', 'name'), 'farms' => $org->operationalSites()->withTrashed()->whereRelation('type', 'name', 'Farm')->orderBy('name')->orderBy('id')->get(['id', 'name', 'code']),
            'hasReportGuide' => HelpArticleVersion::published(HelpArticleVersion::PRODUCTION_REPORT_GUIDE, 'staff')->exists(),
            'report' => $report, 'currentYear' => (int) now()->format('o'), 'currentWeek' => (int) now()->format('W'),
            'canExport' => Gate::allows('exportWeeklyProduction', $org), 'requiresCode' => $request->user()->hasEnabledTwoFactorAuthentication(),
            'csrfToken' => $request->session()->token(),
        ]);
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
            fputcsv($out, ['Organization', 'Farm code', 'Farm name', 'ISO year', 'ISO week', 'Week start', 'Week end', 'Row type', 'Brand', 'Pack', 'Grade', 'Produced boxes'], escape: '', eol: "\r\n");
            $context = [$this->csvText($org->name), $this->csvText($farm->code), $this->csvText($farm->name), $year, $week, $selection['start'], $selection['end']];
            foreach ($rows as $row) {
                fputcsv($out, [...$context, 'Item', $this->csvText($row->brand), $this->csvText($row->pack), $this->csvText($row->grade), $row->boxes], escape: '', eol: "\r\n");
            }
            fputcsv($out, [...$context, 'Farm total', '', '', '', $rows->first()->total ?? null], escape: '', eol: "\r\n");
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function csvText(string $value): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value;
    }
}
