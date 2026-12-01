<?php

namespace Modules\Inspections\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskCompletionPhoto extends Model
{
    protected $primaryKey = 'audit_event_id';

    public function stream(): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($this->path), 404);
        $extension = $this->mime_type === 'image/jpeg' ? 'jpg' : 'png';

        return $disk->response($this->path, "completion-photo-{$this->audit_event_id}.{$extension}", [
            'Content-Type' => $this->mime_type, 'Content-Length' => (string) $this->size_bytes,
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
