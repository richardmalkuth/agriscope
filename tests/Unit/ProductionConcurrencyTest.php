<?php

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\PublicDemoInitialDataSeeder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('parallel confirmations retain distinct receipts and reject one duplicate', function () {
    if (DB::connection()->getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'agriscope_test' || getenv('CI_RECEIPT_RACE') !== '1') {
        $this->markTestSkipped('Requires the isolated PostgreSQL CI database.');
    }
    $this->seed(PublicDemoInitialDataSeeder::class);
    $org = Organization::where('demo_key', Organization::PUBLIC_DEMO)->sole();
    $actors = User::factory()->count(2)->create();
    $dir = sys_get_temp_dir().'/receipts-'.bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    try {
        foreach ([['26-A', '26-B'], ['26-C', '26-C']] as $index => $numbers) {
            $workers = [];
            foreach ($numbers as $i => $number) {
                $worker = new Process([PHP_BINARY, base_path('tests/receipt-worker.php'), $dir.'/'.$index, (string) $i, (string) $org->id, (string) $actors[$i]->id, $number], base_path());
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $worker->wait();
                expect($worker->isSuccessful())->toBeTrue($worker->getErrorOutput().$worker->getOutput());
            }
            expect(DB::table('production_batches')->where('organization_id', $org->id)->count())->toBe(2 + $index);
            expect((int) DB::table('weekly_production_records')->where('organization_id', $org->id)->sum('produced_boxes'))->toBe(100 * (2 + $index));
        }
    } finally {
        foreach (glob($dir.'/*') as $file) {
            unlink($file);
        }
        rmdir($dir);
    }
});
