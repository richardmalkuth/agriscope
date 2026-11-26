<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('audit:prune', function (): void {
    DB::table('audit_events')
        ->where('occurred_at', '<=', now()->subYearNoOverflow())
        ->delete();
})->purpose('Remove organization audit events after one year')->daily();
