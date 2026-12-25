<?php

namespace Modules\Inspections\Actions;

use App\Actions\InspectionCatalog;
use App\Actions\WorkbookImportHistory;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmInspectionPreview
{
    public function handle(Organization $organization, User $user, int $previewId, bool $generated = false): int
    {
        return DB::transaction(function () use ($organization, $user, $previewId, $generated): int {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $preview = DB::table('inspection_previews')->where('organization_id', $organization->id)
                ->where('user_id', $user->id)->where('created_at', '>', now()->subDays(90))->where('id', $previewId)->lockForUpdate()->firstOrFail();
            $saved = DB::table('inspection_submissions')->where('organization_id', $organization->id)->where('preview_id', $previewId)->value('id');
            if ($saved !== null) {
                return (int) $saved;
            }
            abort_unless($preview->ready && $preview->validated_boxes, 409, 'Upload a workbook and review a clean preview before confirming.');
            $boxes = json_decode($preview->validated_boxes, true, flags: JSON_THROW_ON_ERROR);
            $existing = DB::table('inspection_boxes')->where('organization_id', $organization->id)
                ->whereIn('box_code', array_column($boxes, 'code'))->pluck('box_code')->flip();
            $farms = $organization->operationalSites()->whereRelation('type', 'name', 'Farm')
                ->whereIn('id', array_unique(array_column($boxes, 'farm_id')))->lockForUpdate()->get()->keyBy('id');
            $catalog = InspectionCatalog::options($organization, true);
            $defectRules = InspectionDefects::activeCountingRules(lock: true);
            $errors = [];
            foreach ($boxes as $box) {
                $option = $catalog[$box['selection'] ?? ''] ?? null;
                if ($option === null || $option['id'] !== ($box['customer_product_specification_id'] ?? null)) {
                    $errors[] = "Row {$box['row']}: the product selection is unavailable. Download a fresh template and preview again.";
                }
                foreach ($box['hands'] as $hand) {
                    foreach ($hand['defects'] as $defect) {
                        $code = $defect['code'];
                        if (! array_key_exists($code, $defectRules) || ($defectRules[$code] && $defect['count'] !== $hand['fingers'])) {
                            $errors[] = "Row {$box['row']}: the rule for defect {$code} changed. Preview the workbook again.";
                        }
                    }
                }
                $farm = $farms->get($box['farm_id']);
                if ($existing->has($box['code'])) {
                    $errors[] = "Row {$box['row']}: box {$box['code']} was already inspected.";
                } elseif (! $farm || ($farm->box_farm_code ?? $farm->code) !== $box['farm_code']) {
                    $errors[] = "Row {$box['row']}: the farm for box {$box['code']} changed. Preview again.";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages(['confirmation' => implode(' ', $errors)]);
            }
            if (! $generated) {
                InspectionUploadWindow::ensureOpen($user, $preview->iso_year, $preview->iso_week, 'confirmation');
            } else {
                abort_unless($organization->isPublicDemo() && app()->runningInConsole() && $user->trashed(), 403);
            }
            if ($organization->isPublicDemo() && DB::table('inspection_weekly_publications')->where('organization_id', $organization->id)->where('reporting_week', sprintf('%04d-W%02d', $preview->iso_year, $preview->iso_week))->whereIn('farm_id', array_column($boxes, 'farm_id'))->exists()) {
                throw ValidationException::withMessages(['confirmation' => 'This farm week has already been published.']);
            }
            $id = DB::table('inspection_submissions')->insertGetId(['organization_id' => $organization->id, 'user_id' => $user->id,
                'preview_id' => $previewId, 'filename' => $preview->filename, 'reporting_week' => sprintf('%04d-W%02d', $preview->iso_year, $preview->iso_week), 'created_at' => now()]);
            $defects = [];
            foreach ($boxes as $box) {
                $boxId = DB::table('inspection_boxes')->insertGetId(['organization_id' => $organization->id, 'submission_id' => $id,
                    'farm_id' => $box['farm_id'], 'customer_id' => $catalog[$box['selection']]['customer_id'], 'box_code' => $box['code'], 'farm_code' => $box['farm_code'], 'occurrences' => $box['occurrences'],
                    'score' => $box['score'], 'sample' => json_encode($box, JSON_THROW_ON_ERROR)]);
                foreach ($box['defects'] as $code => $count) {
                    $defects[] = ['box_id' => $boxId, 'code' => $code, 'occurrences' => $count];
                    if (count($defects) === 300) {
                        DB::table('inspection_box_defects')->insert($defects);
                        $defects = [];
                    }
                }
            }

            if ($defects) {
                DB::table('inspection_box_defects')->insert($defects);
            }
            WorkbookImportHistory::confirmed($organization, $user, 'inspection', $previewId);

            return $id;
        }, 3);
    }
}
