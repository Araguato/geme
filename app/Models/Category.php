<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'show_in_catalog',
        'prep_area',
        'image_path',
        'warranty_months',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'show_in_catalog' => 'boolean',
    ];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
