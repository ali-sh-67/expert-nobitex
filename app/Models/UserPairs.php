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

    #[\Override]
    protected function casts(): array
    {
        return [
            'setting' => 'array',
        ];
    }
    /**
     * @return BelongsTo<User,UserPairs>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
