<?php

namespace App\Actions;

use App\Models\Organization;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class WorkbookImportHistory
{
    public const WORKFLOWS = ['production', 'estimate', 'inspection'];

    public const STATUSES = ['processing', 'ready', 'confirmed', 'rejected', 'failed'];

    /**
     * @template T
     *
     * @param  Closure(int|null, float): T  $preview
     * @return T
     */
    public static function track(Organization $organization, User $user, string $workflow, mixed $file, Closure $preview, ?string $week = null): mixed
    {
        $started = microtime(true);
        if (! $file instanceof UploadedFile) {
            return $preview(null, $started);
        }
        $limited = $user->isPublicDemoParticipant($organization);
        $key = 'demo-workbook-upload:'.$user->id;
        $lock = $limited ? Cache::lock($key.':preview', 120) : null;
        if ($lock && ! $lock->get()) {
            throw ValidationException::withMessages(['workbook' => 'A workbook is already being checked. Wait for that preview to finish.']);
        }
        try {
            if ($limited && Cache::has($key)) {
                throw ValidationException::withMessages(['workbook' => 'Demo accounts can upload one workbook every 24 hours across production and inspections.']);
            }

            $id = DB::table('workbook_import_runs')->insertGetId([
                'organization_id' => $organization->id,
                'user_id' => $user->id,
                'workflow' => $workflow,
                'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'week' => $week,
                'status' => 'processing',
                'created_at' => now(),
            ]);
            try {
                IssuedDemoWorkbook::verify($organization, $user, $workflow, $file);

                $result = $preview($id, $started);
                if ($limited && DB::table('workbook_import_runs')->where('id', $id)->where('status', 'ready')->exists()) {
                    Cache::put($key, true, now()->addDay());
                }

                return $result;
            } catch (ValidationException $exception) {
                self::finishPreview($id, $started, errors: self::validationErrors($exception));
                throw $exception;
            } catch (Throwable $exception) {
                DB::table('workbook_import_runs')->where('id', $id)->where('status', 'processing')->update([
                    'status' => 'failed',
                    'validation_ms' => self::elapsed($started),
                ]);
                throw $exception;
            }
        } finally {
            $lock?->release();
        }
    }

    /** @param list<string> $errors */
    public static function finishPreview(?int $id, float $started, ?string $week = null, ?int $entries = null, array $errors = [], ?int $inspectionPreviewId = null): void
    {
        if ($id === null) {
            return;
        }

        DB::table('workbook_import_runs')->where('id', $id)->where('status', 'processing')->update(array_filter([
            'status' => $errors === [] ? 'ready' : 'rejected',
            'week' => $week,
            'entries' => $entries,
            'error_count' => count($errors),
            'validation_ms' => self::elapsed($started),
            'errors' => self::encodeErrors($errors),
            'inspection_preview_id' => $inspectionPreviewId,
        ], fn (mixed $value): bool => $value !== null));
    }

    public static function confirmed(Organization $organization, User $user, string $workflow, ?int $reference): void
    {
        self::run($organization, $user, $workflow, $reference)->where('status', '!=', 'confirmed')->update([
            'status' => 'confirmed', 'confirmed_at' => now(), 'error_count' => 0, 'errors' => null,
        ]);
    }

    public static function confirmationRejected(Organization $organization, User $user, string $workflow, ?int $reference, ValidationException $exception): void
    {
        $errors = self::validationErrors($exception);
        self::run($organization, $user, $workflow, $reference)->where('status', '!=', 'confirmed')->update([
            'status' => 'rejected', 'error_count' => count($errors), 'errors' => self::encodeErrors($errors),
        ]);
    }

    private static function run(Organization $organization, User $user, string $workflow, ?int $reference): Builder
    {
        $column = $workflow === 'inspection' ? 'inspection_preview_id' : 'id';

        return DB::table('workbook_import_runs')->where('organization_id', $organization->id)
            ->where('user_id', $user->id)->where('workflow', $workflow)->where($column, $reference ?? 0);
    }

    private static function elapsed(float $started): int
    {
        return max(0, (int) round((microtime(true) - $started) * 1000));
    }

    /** @return list<string> */
    private static function validationErrors(ValidationException $exception): array
    {
        return array_values(array_filter(array_merge(...array_values($exception->errors())), 'is_string'));
    }

    /** @param list<string> $errors */
    private static function encodeErrors(array $errors): ?string
    {
        if ($errors === []) {
            return null;
        }

        return json_encode(array_map(fn (string $error): string => mb_substr($error, 0, 500), array_slice($errors, 0, 20)), JSON_THROW_ON_ERROR);
    }
}
