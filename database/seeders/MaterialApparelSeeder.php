<?php

namespace Database\Seeders;

use App\Models\Apparel;
use App\Models\Material;
use Illuminate\Database\Seeder;

class MaterialApparelSeeder extends Seeder
{
    public function run(): void
    {
        $katunCombed = Material::firstOrCreate(
            ['nama' => 'Katun Combed 24s — Maroon'],
            ['satuan' => 'meter', 'stok' => 86, 'stok_minimum' => 120]
        );

        $rayonViscose = Material::firstOrCreate(
            ['nama' => 'Rayon Viscose — Ivory'],
            ['satuan' => 'meter', 'stok' => 340, 'stok_minimum' => 100]
        );

        $katunPoplin = Material::firstOrCreate(
            ['nama' => 'Katun Poplin — White'],
            ['satuan' => 'meter', 'stok' => 250, 'stok_minimum' => 80]
        );

        Material::firstOrCreate(
            ['nama' => 'Kancing Batok 18L'],
            ['satuan' => 'pcs', 'stok' => 1350, 'stok_minimum' => 400]
        );

        Material::firstOrCreate(
            ['nama' => 'Benang Jahit — Burgundy'],
            ['satuan' => 'roll', 'stok' => 0, 'stok_minimum' => 30]
        );

        Apparel::firstOrCreate(
            ['kode' => 'DRS-A17'],
            [
                'nama' => 'Aurelia Midi Dress',
                'material_id' => $katunCombed->id,
                'bahan' => $katunCombed->nama,
                'kebutuhan_per_pcs' => 2.4,
                'satuan' => 'meter',
            ]
        );

        Apparel::firstOrCreate(
            ['kode' => 'BLS-K04'],
            [
                'nama' => 'Kirana Puff Blouse',
                'material_id' => $rayonViscose->id,
                'bahan' => $rayonViscose->nama,
                'kebutuhan_per_pcs' => 1.6,
                'satuan' => 'meter',
            ]
        );

        Apparel::firstOrCreate(
            ['kode' => 'KMS-P21'],
            [
                'nama' => 'Pilar Oversized Shirt',
                'material_id' => $katunPoplin->id,
                'bahan' => $katunPoplin->nama,
                'kebutuhan_per_pcs' => 1.9,
                'satuan' => 'meter',
            ]
        );
    }
}

