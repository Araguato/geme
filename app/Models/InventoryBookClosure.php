<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryBookClosure extends Model
{
    protected $fillable = [
        'period', 'snapshot', 'hash', 'closed_by', 'closed_at',
        'reopened_by', 'reopened_at', 'reopen_reason',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
        'reopened_at' => 'datetime',
    ];

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reopenedBy()
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /** Cierre vigente (no reabierto) de un período. */
    public static function activeFor(string $period): ?self
    {
        return static::where('period', $period)->whereNull('reopened_at')->latest('id')->first();
    }
}
