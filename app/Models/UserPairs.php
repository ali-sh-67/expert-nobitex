<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPairs extends Model
{
    protected $fillable = [
        'user_id',
        'setting',
    ];

    protected function casts(): array
    {
        return [
            'setting' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
