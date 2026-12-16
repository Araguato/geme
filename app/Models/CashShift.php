<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashShift extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'sales_location_id',
        'opened_at',
        'closed_at',
        'opening_amount',
        'closing_amount',
        'is_active',
        'counted_cash',
        'counted_cash_bs',
        'counted_punto',
        'counted_pagomovil',
        'counted_cashea',
        'counted_other',
        'difference',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'counted_cash' => 'float',
        'counted_cash_bs' => 'float',
        'counted_punto' => 'float',
        'counted_pagomovil' => 'float',
        'counted_cashea' => 'float',
        'counted_other' => 'float',
        'difference' => 'float',
    ];

    /**
     * Turno abierto del usuario: cada cajero vende y cierra solo su propia caja.
     */
    public static function activeFor(?User $user): ?self
    {
        if (!$user) {
            return null;
        }

        return static::where('is_active', true)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function salesLocation()
    {
        return $this->belongsTo(SalesLocation::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
