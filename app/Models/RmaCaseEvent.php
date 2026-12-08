<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de un caso de garantía: cada cambio de estado con quién, cuándo y nota. */
class RmaCaseEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['rma_case_id', 'user_id', 'from_status', 'to_status', 'note'];

    protected $casts = ['created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
