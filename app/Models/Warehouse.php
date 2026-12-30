<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'description',
        'address',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * ID del depósito principal (código MAIN si existe, o el primer depósito activo).
     */
    public static function defaultId(): ?int
    {
        $mainId = static::where('code', 'MAIN')->where('is_active', true)->value('id')
            ?? static::where('code', 'MAIN')->value('id');

        if ($mainId) {
            return (int) $mainId;
        }

        $firstId = static::where('is_active', true)->orderBy('sort_order')->orderBy('id')->value('id');

        return $firstId ? (int) $firstId : null;
    }

    /**
     * Si la instalación tiene un único depósito activo, devuelve su ID; si hay varios (o ninguno), null.
     */
    public static function soleActiveId(): ?int
    {
        $ids = static::where('is_active', true)->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
