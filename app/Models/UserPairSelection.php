<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPairSelection extends Model
{
    protected $fillable = [
        'user_id',
        'symbol',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, UserPairSelection>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
