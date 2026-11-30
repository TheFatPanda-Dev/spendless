<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The dates a user set on one subscription expense. Without a row, it starts on the
 * day it was paid and has no end. Ongoing ones run until cancelled, so the missing end
 * date is expected.
 */
class Subscription extends Model
{
    protected $fillable = [
        'user_id',
        'bank_transaction_id',
        'starts_on',
        'ends_on',
        'ongoing',
        'week_reminder_sent_at',
        'three_day_reminder_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'ongoing' => 'boolean',
            'week_reminder_sent_at' => 'datetime',
            'three_day_reminder_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'bank_transaction_id');
    }
}
