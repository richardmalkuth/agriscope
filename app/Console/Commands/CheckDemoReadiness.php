<?php

namespace App\Console\Commands;

use App\Actions\DemoSchedule;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

#[Signature('demo:check {--send-test : Send one test email to the configured demo owner}')]
#[Description('Check public demo configuration without printing secrets')]
final class CheckDemoReadiness extends Command
{
    public function handle(Schedule $schedule): int
    {
        $url = config('app.url');
        $owner = config('demo.owner_email');
        $checks = [
            'HTTPS and application key' => str_starts_with($url, 'https://') && filled(config('app.key')) && ! config('app.debug'),
            'Turnstile' => config('services.turnstile.enabled') && filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key')) && config('services.turnstile.hostname') === parse_url($url, PHP_URL_HOST),
            'Mail credentials' => match (config('mail.default')) {
                'brevo' => filled(config('mail.mailers.brevo.username')) && filled(config('mail.mailers.brevo.password')),
                'resend' => filled(config('services.resend.key')),
                default => false,
            },
            'Sender and owner' => filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) && filter_var($owner, FILTER_VALIDATE_EMAIL),
            'Demo database' => Organization::where('demo_key', Organization::PUBLIC_DEMO)->exists(),
        ];
        foreach (DemoSchedule::TASKS as $activity => $cron) {
            $checks["Schedule $activity"] = collect($schedule->events())->contains(fn ($event) => str_contains((string) $event->command, 'demo:activity '.$activity) && $event->expression === $cron);
        }
        foreach ($checks as $name => $ok) {
            $this->line(($ok ? 'PASS ' : 'FAIL ').$name);
        }
        if (in_array(false, $checks, true)) {
            return self::FAILURE;
        }
        if ($this->option('send-test')) {
            Mail::raw('AgriScope demo mail check.', fn ($message) => $message->to($owner)->subject('AgriScope delivery check'));
            $this->info('Mail submitted. Verify receipt in the owner inbox.');
        }

        return self::SUCCESS;
    }
}
