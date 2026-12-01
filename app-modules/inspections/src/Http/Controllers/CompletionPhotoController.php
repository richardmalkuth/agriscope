<?php

namespace Modules\Inspections\Http\Controllers;

use App\Actions\VerifySensitiveActionCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompletionPhotoController
{
    public function show(Request $request, int $organizationId, int $issueId, int $eventId, VerifySensitiveActionCode $verification): StreamedResponse|RedirectResponse
    {
        $photo = DB::table('task_completion_photos as photos')
            ->join('audit_events as events', 'events.id', '=', 'photos.audit_event_id')
            ->where('events.organization_id', $organizationId)->where('events.operational_issue_id', $issueId)
            ->where('events.id', $eventId)->firstOrFail(['photos.path', 'photos.mime_type', 'photos.size_bytes']);
        if (! $verification->allows($request->user(), $request->input('authenticator_code'))) {
            return to_route('issues.show', [$organizationId, $issueId])->withErrors([
                'photo_code_'.$eventId => 'Enter a fresh six-digit code from your authenticator.',
            ]);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->exists($photo->path), 404);
        $extension = $photo->mime_type === 'image/jpeg' ? 'jpg' : 'png';

        return $disk->response($photo->path, "completion-photo-{$eventId}.{$extension}", [
            'Content-Type' => $photo->mime_type, 'Content-Length' => (string) $photo->size_bytes,
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
