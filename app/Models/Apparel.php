<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Apparel extends Model
{
    use HasFactory;

    protected $table = 'apparels';

    protected $fillable = [
        'kode',
        'nama',
        'material_id',
        'bahan',
        'kebutuhan_per_pcs',
        'satuan',
    ];

    protected $casts = [
        'kebutuhan_per_pcs' => 'float',
    ];

    protected $appends = [
        'kebutuhan',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    protected function kebutuhan(): Attribute
    {
        return Attribute::make(
            get: function () {
                $val = rtrim(rtrim(number_format((float) $this->kebutuhan_per_pcs, 2, ',', '.'), '0'), ',');
                return "{$val} {$this->satuan} / pcs";
            }
        );
    }
}

