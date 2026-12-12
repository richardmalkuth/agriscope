<?php

namespace App\Console\Commands;

use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportProductCatalog extends Command
{
    protected $signature = 'catalog:import {file : Reviewed CSV of brand, pack type, packs per box, consignee and market} {--organization= : Target organization ID} {--apply : Save validated assignments}';

    protected $description = 'Validate or load a private Class A, 13 kg inspection catalog';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (! is_file($path) || ! is_readable($path) || ($file = fopen($path, 'rb')) === false) {
            $this->error('Supply a readable catalog CSV.');

            return self::FAILURE;
        }
        $headers = ['brand', 'pack_type', 'packs_per_box', 'consignee', 'market'];
        $rows = [];
        try {
            if (fgetcsv($file, escape: '') !== $headers) {
                $this->error('Expected columns: '.implode(', ', $headers));

                return self::FAILURE;
            }
            $number = 1;
            while (($values = fgetcsv($file, escape: '')) !== false) {
                $number++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($headers)) {
                    $this->error("Expected five columns in row {$number}.");

                    return self::FAILURE;
                }
                $row = array_combine($headers, array_map(static fn (?string $value): string => trim($value ?? ''), $values));
                if (Validator::make($row, ['brand' => 'required|string|max:255', 'pack_type' => 'required|in:HP,CP', 'packs_per_box' => 'required|integer|min:1|max:2147483647', 'consignee' => 'required|string|max:255', 'market' => 'required|string|max:255'])->fails()) {
                    $this->error("Invalid catalog row {$number}.");

                    return self::FAILURE;
                }
                $rows[] = $row;
            }
            if (! $rows || ! feof($file)) {
                $this->error('No complete catalog was read.');

                return self::FAILURE;
            }
        } finally {
            fclose($file);
        }
        if (! $this->option('apply')) {
            $this->info(count($rows).' rows validated.');

            return self::SUCCESS;
        }
        $id = $this->option('organization');
        $org = is_string($id) && ctype_digit($id) ? Organization::find($id) : null;
        if (! $org) {
            $this->error('Select a valid organization.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($org, $rows): void {
            Organization::whereKey($org->id)->lockForUpdate()->firstOrFail();
            foreach ($rows as $row) {
                $item = $org->productSpecifications()->firstOrCreate(['brand' => $row['brand'], 'pack_type' => $row['pack_type'], 'packs_per_box' => (int) $row['packs_per_box'], 'grade' => 'A', 'nominal_box_weight_kg' => 13]);
                $customers = $org->customers()->withTrashed()->where('name', $row['consignee'])->get();
                if ($customers->count() > 1 || $customers->first()?->trashed()) {
                    throw new \RuntimeException('Resolve the ambiguous or archived consignee before importing.');
                }
                $customer = $customers->first() ?? $org->customers()->create(['name' => $row['consignee']]);
                $market = ['organization_id' => $org->id, 'name' => $row['market']];
                DB::table('markets')->insertOrIgnore($market);
                DB::table('customer_product_specifications')->insertOrIgnore(['organization_id' => $org->id, 'product_specification_id' => $item->id, 'customer_id' => $customer->id, 'market_id' => DB::table('markets')->where($market)->soleValue('id')]);
            }
        });
        $this->info(count($rows).' rows applied.');

        return self::SUCCESS;
    }
}
