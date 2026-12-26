<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\PublicDemoInitialDataSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== getenv('DB_DATABASE') || config('mail.default') !== 'array') {
    exit(1);
}
$app->make(Vite::class)->useHotFile(__DIR__.'/no-hot');
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
Date::setTestNow(CarbonImmutable::parse('2026-12-24 18:00 Asia/Manila'));
if (isset($input['setup'])) {
    Artisan::call('migrate', ['--force' => true]);
    (new PublicDemoInitialDataSeeder)->setContainer($app)->run();
    $org = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $user = User::factory()->create(['email' => 'jordan@example.test', 'name' => 'Jordan Reed', 'password' => $input['setup']]);
    app(ConfigureOrganizationRoles::class)->handle($org, $user);
    foreach (['2026-12-07', '2026-12-18', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $day) {
        Date::setTestNow(CarbonImmutable::parse($day.' 18:00 Asia/Manila'));
        foreach ($day === '2026-12-18' ? ['estimate'] : ['actual', 'inspection'] as $task) {
            if (Artisan::call('demo:activity', ['activity' => $task]) !== 0) {
                throw new RuntimeException(Artisan::output());
            }
        }
    }
    echo json_encode(['upload' => route('production.upload.show', [$org, 'actual']), 'publish' => route('inspection-publications.index', [$org, 'week' => '2026-W50'])]);
    exit;
}
$files = [];
if (isset($input['file'])) {
    $path = tempnam(sys_get_temp_dir(), 'browser-test');
    file_put_contents($path, base64_decode($input['file']['body']));
    $files['workbook'] = new UploadedFile($path, $input['file']['name'], test: true);
}
$request = Request::create($input['url'], $input['method'], $input['fields'], $input['cookies'], $files, content: base64_decode($input['body']));
$request->headers->add($input['headers']);
$response = $kernel->handle($request);
ob_start();
$response->sendContent();
$content = ob_get_clean();
$cookies = [];
foreach ($response->headers->getCookies() as $cookie) {
    $cookies[$cookie->getName()] = $cookie->getValue();
}
$kernel->terminate($request, $response);
if (isset($path)) {
    @unlink($path);
}
echo json_encode(['status' => $response->getStatusCode(), 'body' => base64_encode($content), 'headers' => $response->headers->allPreserveCaseWithoutCookies(), 'cookies' => $cookies], JSON_THROW_ON_ERROR);
