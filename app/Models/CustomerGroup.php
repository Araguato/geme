<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerGroup extends Model
{
    public const COLORS = [
        'primary' => 'Azul',
        'success' => 'Verde',
        'info' => 'Celeste',
        'warning' => 'Amarillo',
        'danger' => 'Rojo',
        'secondary' => 'Gris',
        'dark' => 'Oscuro',
    ];

    protected $fillable = [
        'name',
        'color',
        'description',
    ];

    public function parties()
    {
        return $this->belongsToMany(Party::class, 'customer_group_party');
    }
}
