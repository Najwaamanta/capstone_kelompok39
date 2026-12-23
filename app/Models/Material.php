<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use HasFactory;

    protected $table = 'materials';

    protected $fillable = [
        'nama',
        'satuan',
        'stok',
        'stok_minimum',
    ];

    protected $casts = [
        'stok' => 'float',
        'stok_minimum' => 'float',
    ];

    public function apparels(): HasMany
    {
        return $this->hasMany(Apparel::class, 'material_id');
    }
}

