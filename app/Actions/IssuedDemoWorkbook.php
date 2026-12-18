<?php

namespace App\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class IssuedDemoWorkbook
{
    public static function record(Organization $organization, User $user, string $workflow, string $path): void
    {
        if (! $user->isPublicDemoParticipant($organization)) {
            return;
        }
        $digest = hash_file('sha256', $path);
        if ($digest === false || ! Cache::put(self::key($organization, $user, $workflow, $digest), true, now()->addDays(7))) {
            throw new RuntimeException('Unable to register the sample workbook.');
        }
    }

    public static function verify(Organization $organization, User $user, string $workflow, UploadedFile $file): void
    {
        if (! $user->isPublicDemoParticipant($organization)) {
            return;
        }
        if ($file->isValid() && $file->getSize() <= 5 * 1024 * 1024) {
            $digest = hash_file('sha256', $file->getPathname());
            if ($digest !== false && Cache::has(self::key($organization, $user, $workflow, $digest))) {
                return;
            }
        }
        throw ValidationException::withMessages(['workbook' => 'Upload an unchanged sample workbook downloaded from this account for this workflow within the past seven days.']);
    }

    private static function key(Organization $organization, User $user, string $workflow, string $digest): string
    {
        return "demo-workbook:{$organization->id}:{$user->id}:{$workflow}:{$digest}";
    }
}
