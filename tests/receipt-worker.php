<?php

use App\Models\Organization;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Modules\Production\Actions\ProductionBatches;

if (PHP_SAPI !== 'cli' || getenv('CI_RECEIPT_RACE') !== '1') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'agriscope_test') {
    exit(1);
}
[, $barrier,$index,$orgId,$actor,$receipt] = $argv;
$org = Organization::findOrFail($orgId);
$service = app(ProductionBatches::class);
$catalog = $service->catalog($org);
$farm = array_key_first($catalog['farms']);
$lines = [2 => ['farm' => (string) $farm, 'facility' => (string) array_key_first($catalog['farms'][$farm]['facilities']), 'date' => '2026-12-21', 'receipt' => $receipt, 'product' => array_key_first($catalog['products']), 'quantity' => '100']];
$groups = $service->preview($org, '2026-W52', $lines);
touch($barrier.'-'.$index);
$deadline = microtime(true) + 10;
while (! is_file($barrier.'-'.(1 - $index))) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Parallel preview timed out.');
    }
    usleep(10000);
}
try {
    $service->confirm($org, (int) $actor, '2026-W52', $lines, $groups, null);
} catch (ValidationException $error) {
    if ($receipt !== '26-C' || ! str_contains($error->getMessage(), 'already confirmed')) {
        throw $error;
    }
}
