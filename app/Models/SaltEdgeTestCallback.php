<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A callback Salt Edge sent, kept so the Salt Edge test page can show it.
 */
class SaltEdgeTestCallback extends Model
{
    protected $table = 'saltedge_test_callbacks';

    public const SIGNATURE_VERIFIED = 'verified';

    public const SIGNATURE_INVALID = 'invalid';

    public const SIGNATURE_UNCHECKED = 'unchecked';

    protected $fillable = [
        'type',
        'customer_id',
        'connection_id',
        'signature_status',
        'payload',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
