<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_defects', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->boolean('counts_all_fingers')->default(false);
            $table->timestamps();
        });

        $defects = [
            'CRD' => 'Crownride',
            'NB' => 'New Bruise',
            'NS' => 'New Scar',
            'PB' => 'Pack Bruise',
            'PS' => 'Point Scar',
            'NI' => 'Neck Injury',
            'MF' => 'Mutilated Finger',
            'TB' => 'Transit Bruise',
            'KC' => 'Knife Cut',
            'OS' => 'Old Scar',
            'OB' => 'Old Bruise',
            'MS' => 'Maturity Stain',
            'WS' => 'Watersoak',
            'CS' => 'Corky Scab',
            'NLS' => 'New Latex Stain',
            'OLS' => 'Old Latex Stain',
            'BZ' => 'Bronzing',
            'SPK' => 'Speckling',
            'CB' => 'Chemical Burn',
            'SP' => 'Split Peel',
            'SC' => 'Scratches',
            'OD' => 'Oviposition Damage',
            'NT' => 'Nipple Tip',
            'SB' => 'Sunburn',
            'SS' => 'Sunscald',
            'FRK' => 'Freckle',
            'CE' => 'Cigar End',
            'FS' => 'Fruit Spot',
            'CH' => 'Chimera',
            'MQ' => 'Moquillo',
            'WF' => 'Wild Fingers',
            'SF' => 'Short Finger',
            'UC' => 'Under Calibration',
            'OC' => 'Over Calibration',
            'UW' => 'Underweight',
            'UBP' => 'Unripe Banana Peel',
            'MB' => 'Maturity Bronzing',
            'MH' => 'Mechanical Handling',
            'FR' => 'Fruit Rot',
            'TFF' => 'Thrips Flower Damage',
            'CHR' => 'Crown Rot',
            'CHI' => 'Chilling Injury',
            'PSP' => 'Puncture / Skin Penetration',
            'FF' => 'Fused Fingers',
            'GLS' => 'Green Latex Stain',
            'FRT' => 'Fruit Rust Thrips',
            'DD' => 'Dehanding Damage',
            'UP' => 'Unhealed Puncture',
            'SM' => 'Sooty Mold',
            'SCR' => 'Scarring',
            'AD' => 'Animal Damage',
            'CHS' => 'Chemical Spray',
            'GS' => 'Green Soft',
            'UB' => 'Unacceptable Bruise',
            'CHD' => 'Crown Handling Damage',
            'SGRT' => 'Soft Green Ripened Tolerance',
            'SI' => 'Severe Impact',
            'SMK' => 'Smoke Damage',
            'BC' => 'Broken Crown',
        ];
        $timestamp = now();
        $rows = [];
        foreach ($defects as $code => $name) {
            $rows[] = ['code' => $code, 'name' => $name, 'counts_all_fingers' => $code === 'UW',
                'created_at' => $timestamp, 'updated_at' => $timestamp];
        }
        DB::table('inspection_defects')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_defects');
    }
};
