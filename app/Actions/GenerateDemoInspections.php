<?php

namespace App\Actions;

use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Inspections\Actions\ConfirmInspectionPreview;
use Modules\Inspections\Actions\InspectionDemoWorkbook;
use Modules\Inspections\Actions\InspectionWorkbookTemplate;
use Modules\Inspections\Actions\PreviewInspectionWorkbook;
use RuntimeException;

final class GenerateDemoInspections
{
    public function __construct(private InspectionWorkbookTemplate $template, private PreviewInspectionWorkbook $preview, private ConfirmInspectionPreview $confirm) {}

    public function generate(Organization $org, User $actor, CarbonImmutable $date, int $run, float $started, string $filename): void
    {
        abort_unless($org->isPublicDemo() && $actor->trashed() && app()->runningInConsole(), 403);
        $year = (int) $date->format('o');
        $week = (int) $date->format('W');
        $codes = InspectionDemoWorkbook::sampleCodes($org, $year, $week, (int) $date->format('N'), 100);
        $file = tmpfile();
        if (! $file) {
            throw new RuntimeException('Cannot create a temporary demo workbook.');
        }
        try {
            $path = stream_get_meta_data($file)['uri'] ?? throw new RuntimeException('Temporary workbook has no path.');
            $this->template->write($org, $path, $year, $week, $codes);
            $result = $this->preview->handle($path, $org, $year, $week, generated: true);
        } finally {
            fclose($file);
        }
        if (! $result['ready'] || $result['samples'] !== 100) {
            throw new RuntimeException($result['errors'][0]['reason'] ?? 'Expected 100 generated inspection boxes.');
        }
        $id = DB::table('inspection_previews')->insertGetId([
            'organization_id' => $org->id, 'user_id' => $actor->id, 'created_at' => now(),
            'iso_year' => $year, 'iso_week' => $week, 'filename' => $filename,
            'validated_boxes' => json_encode($result['boxes'], JSON_THROW_ON_ERROR),
            'ready' => true, 'samples' => $result['samples'], 'errors' => '[]',
        ]);
        WorkbookImportHistory::finishPreview($run, $started, $date->format('o-\WW'), $result['samples'], [], $id);
        $this->confirm->handle($org, $actor, $id, generated: true);
    }
}
