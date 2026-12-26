<?php

namespace App\Http\Controllers;

use App\Actions\DemoSchedule;
use App\Actions\WorkbookImportHistory;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class IntegrationMonitorController
{
    public function __invoke(Request $request, int $organizationId): Response
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        Gate::authorize('viewIntegrationMonitor', $organization);
        $actor = $request->user();
        $systemAccess = $actor->hasSystemAccess();
        $workflows = [];
        if ($systemAccess || Gate::allows('enterWeeklyProduction', $organization)) {
            $workflows[] = 'production';
            $workflows[] = 'estimate';
        }
        if ($systemAccess || Gate::allows('previewInspectionUpload', $organization)) {
            $workflows[] = 'inspection';
        }
        abort_if($workflows === [], 403);
        $teamView = $systemAccess || $actor->hasRole('Organization Administrator');
        $filters = $request->validate([
            'workflow' => ['nullable', Rule::in($workflows)],
            'status' => ['nullable', Rule::in(WorkbookImportHistory::STATUSES)],
        ]);

        $runs = DB::table('workbook_import_runs as runs')
            ->leftJoin('users as uploader', 'uploader.id', '=', 'runs.user_id')
            ->where('runs.organization_id', $organizationId)
            ->where('runs.created_at', '>', now()->subDays(90))
            ->whereIn('runs.workflow', $workflows)
            ->when(! $teamView, fn ($query) => $query->where('runs.user_id', $actor->id))
            ->when($filters['workflow'] ?? null, fn ($query, $workflow) => $query->where('runs.workflow', $workflow))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('runs.status', $status))
            ->orderByDesc('runs.id')->simplePaginate(25, ['runs.*', 'uploader.name as uploader'])
            ->appends($filters);
        $rows = array_map(function (stdClass $run) use ($actor): array {
            $ownsRun = $run->user_id === $actor->id;

            return [
                'id' => $run->id, 'workflow' => $run->workflow, 'filename' => $run->filename,
                'week' => $run->week, 'status' => $run->status, 'uploader' => $run->uploader,
                'entries' => $run->entries, 'errorCount' => $run->error_count, 'validationMs' => $run->validation_ms,
                'createdAt' => $run->created_at, 'confirmedAt' => $run->confirmed_at,
                'errors' => $ownsRun && $run->errors !== null ? json_decode($run->errors, true, flags: JSON_THROW_ON_ERROR) : [],
                'inspectionPreviewId' => $ownsRun ? $run->inspection_preview_id : null,
            ];
        }, $runs->items());

        return Inertia::render('integration-monitor', [
            'organizationId' => $organizationId, 'schedule' => $teamView ? DemoSchedule::rows($organization) : [], 'teamView' => $teamView, 'workflows' => $workflows,
            'filters' => $filters, 'runs' => [
                'data' => $rows, 'prev_page_url' => $runs->previousPageUrl(), 'next_page_url' => $runs->nextPageUrl(),
            ],
        ]);
    }
}
