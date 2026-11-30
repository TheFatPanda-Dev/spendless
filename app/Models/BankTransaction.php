<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BankTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'bank_connection_id',
        'bank_account_id',
        'category_id',
        'category_manually_set',
        'transfer_account_id',
        'transfer_partner_id',
        'external_uid',
        'merchant_name',
        'payee',
        'name',
        'amount',
        'currency',
        'date',
        'pending',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'decimal:2',
            'pending' => 'boolean',
            'category_manually_set' => 'boolean',
            'tag_rules_applied' => 'boolean',
        ];
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'bank_transaction_tag');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(BankConnection::class, 'bank_connection_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    /**
     * The other of the user's own accounts this transfer came from or went to.
     */
    public function transferAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'transfer_account_id');
    }

    /**
     * The same transfer as recorded on the other account; it points back here.
     */
    public function transferPartner(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transfer_partner_id');
    }

    public function assignedCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
