<?php

use App\Actions\DemoSchedule;
use App\Models\Organization;
use Illuminate\Support\Facades\Mail;

test('demo checks fail closed and do not print secrets or send mail by default', function () {
    Mail::fake();
    $this->artisan('demo:check')->assertFailed();
    $org = Organization::factory()->create(['demo_key' => Organization::PUBLIC_DEMO]);
    config(['app.url' => 'https://demo.example.test', 'app.debug' => false, 'services.turnstile.enabled' => true, 'services.turnstile.hostname' => 'demo.example.test', 'services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'private-test-key', 'mail.default' => 'brevo', 'mail.mailers.brevo.username' => 'test', 'mail.mailers.brevo.password' => 'private-test-key', 'demo.owner_email' => 'owner@example.test', 'mail.from.address' => 'sender@example.test']);
    $this->artisan('demo:check')->doesntExpectOutputToContain('private-test-key')->assertSuccessful();
    Mail::assertNothingSent();
    DemoSchedule::record('estimate', 'failure');
    expect(DemoSchedule::rows($org)[0]['failure'])->not->toBeNull()
        ->and(DemoSchedule::rows(Organization::factory()->create()))->toBe([]);
});
