<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A possible transfer between two of the user's own accounts that the user decides on:
 * "suggested" waits for Link or "Not a transfer"; "dismissed" is never suggested again.
 */
class TransferMatch extends Model
{
    public const STATUS_SUGGESTED = 'suggested';

    public const STATUS_DISMISSED = 'dismissed';

    protected $fillable = [
        'user_id',
        'outgoing_transaction_id',
        'incoming_transaction_id',
        'status',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outgoing(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'outgoing_transaction_id');
    }

    public function incoming(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'incoming_transaction_id');
    }
}
