<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The dates a user set on one subscription (payments to the same payee under the
 * Subscriptions category). Without a row, it starts on the first payment and has no end.
 */
class Subscription extends Model
{
    protected $fillable = ['user_id', 'key', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
