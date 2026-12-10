<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pairs extends Model
{
    protected $fillable = [
        'symbol',
        'base_symbol',
        'quote_symbol',
        'is_closed',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_closed' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
