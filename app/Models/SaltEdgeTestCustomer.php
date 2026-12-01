<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Salt Edge customer behind a user's Salt Edge test page.
 */
class SaltEdgeTestCustomer extends Model
{
    protected $table = 'saltedge_test_customers';

    protected $fillable = [
        'user_id',
        'customer_id',
        'identifier',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
