<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\VerifySensitiveActionCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Inspections\Models\TaskCompletionPhoto;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompletionPhotoController
{
    public function show(Request $request, int $organizationId, int $issueId, int $eventId, VerifySensitiveActionCode $verification): StreamedResponse|RedirectResponse
    {
        $photo = TaskCompletionPhoto::query()
            ->join('audit_events as events', 'events.id', '=', 'task_completion_photos.audit_event_id')
            ->where('events.organization_id', $organizationId)->where('events.operational_issue_id', $issueId)
            ->where('events.id', $eventId)->firstOrFail(['task_completion_photos.*']);
        if (! $verification->allows($request->user(), $request->input('authenticator_code'))) {
            return to_route('issues.show', [$organizationId, $issueId])->withErrors([
                'photo_code_'.$eventId => 'Enter a fresh six-digit code from your authenticator.',
            ]);
        }

        return $photo->stream();
    }
}
