<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The dates a user set on one subscription (payments to the same payee under the
 * Subscriptions category). Without a row, it starts on the first payment and has no end.
Ongoing ones run until cancelled, so the missing end date is expected.
 */
class Subscription extends Model
{
    protected $fillable = ['user_id', 'key', 'starts_on', 'ends_on', 'ongoing'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'ongoing' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
