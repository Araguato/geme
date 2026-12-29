<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebcastMessage extends Model
{
    protected $fillable = [
        'author_name',
        'author_contact',
        'body',
        'is_host',
        'is_pinned',
        'is_hidden',
        'ip_address',
    ];

    protected $casts = [
        'is_host' => 'boolean',
        'is_pinned' => 'boolean',
        'is_hidden' => 'boolean',
    ];

    public function scopeVisible($query)
    {
        return $query->where('is_hidden', false);
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'author_name' => $this->author_name,
            'body' => $this->body,
            'is_host' => (bool) $this->is_host,
            'is_pinned' => (bool) $this->is_pinned,
            'time' => $this->created_at
                ? $this->created_at->copy()->timezone('America/Caracas')->format('g:i a')
                : '',
        ];
    }
}
