<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    use HasFactory;

    protected $fillable = [
        'rate_date',
        'bs_per_usd',
        'source',
        'created_by',
    ];

    protected $casts = [
        'rate_date' => 'date',
    ];

    /**
     * Guarda siempre AAAA-MM-DD. Con el cast «date» SQLite guardaba «AAAA-MM-DD 00:00:00»,
     * y las búsquedas por día (rate_date <= '2026-12-08') no encontraban la tasa del propio día.
     */
    public function setRateDateAttribute($value): void
    {
        $this->attributes['rate_date'] = $value === null ? null : \Carbon\Carbon::parse($value)->toDateString();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
