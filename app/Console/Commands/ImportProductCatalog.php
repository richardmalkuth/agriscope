<?php

namespace App\Console\Commands;

use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ImportProductCatalog extends Command
{
    protected $signature = 'catalog:import {file : Path to the reviewed catalog CSV} {--organization= : Target organization ID} {--apply : Save validated items}';

    protected $description = 'Validate a reviewed product catalog or apply it to one organization';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (! is_file($path) || ! is_readable($path) || ($file = fopen($path, 'rb')) === false) {
            $this->error('Supply a readable local CSV file.');

            return self::FAILURE;
        }

        try {
            $header = fgetcsv($file, escape: '');
            if ($header !== false) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            }
            if ($header !== ['Item No', 'Source descriptions', 'Pack type', 'Packs per box', 'Review note', 'Grade']) {
                $this->error('The header must match the reviewed catalog CSV.');

                return self::FAILURE;
            }

            $items = [];
            $row = 1;
            $invalid = false;
            while (($values = fgetcsv($file, escape: '')) !== false) {
                $row++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== 6) {
                    $this->error("Row {$row}: expected six columns.");
                    $invalid = true;

                    continue;
                }
                [$code, $description, $type, $count, $note, $grade] = array_map(static fn (?string $value): string => trim($value ?? ''), $values);
                $item = [
                    'code' => $code,
                    'description' => $description,
                    'grade' => $grade === '' ? 'A' : $grade,
                    'pack_type' => $type,
                    'packs_per_box' => in_array(strtolower($count), ['', 'null'], true) ? null : $count,
                ];
                $validator = Validator::make($item, [
                    'code' => ['required', 'string', 'max:255'],
                    'description' => ['required', 'string', 'max:255'],
                    'grade' => [Rule::in(['A', 'B'])],
                    'pack_type' => ['required', Rule::in(['HP', 'CP'])],
                    'packs_per_box' => ['nullable', 'integer', 'between:1,2147483647'],
                ]);
                if ($validator->fails() || $note !== '' || isset($items[$code])) {
                    $fields = $validator->errors()->keys();
                    if ($note !== '') {
                        $fields[] = 'unresolved review note';
                    }
                    if (isset($items[$code])) {
                        $fields[] = 'duplicate item number';
                    }
                    $this->error("Row {$row}: ".implode(', ', $fields));
                    $invalid = true;

                    continue;
                }
                $items[$code] = $item;
            }
            if (! feof($file) || $items === [] || $invalid) {
                $this->error('Catalog validation failed. No items saved.');

                return self::FAILURE;
            }
        } finally {
            fclose($file);
        }

        if (! $this->option('apply')) {
            $this->info(count($items).' items validated. Dry run only.');

            return self::SUCCESS;
        }

        $id = $this->option('organization');
        $organization = is_string($id) && ctype_digit($id) ? Organization::find($id) : null;
        if (! $organization) {
            $this->error('Applying a catalog requires a valid --organization ID.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($organization, $items) {
            foreach ($items as $item) {
                $organization->productSpecifications()->updateOrCreate(['code' => $item['code']], $item);
            }
        });
        $this->info(count($items).' items applied.');

        return self::SUCCESS;
    }
}
