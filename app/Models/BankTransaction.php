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
        'details_manually_set',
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
            'details_manually_set' => 'boolean',
            'tag_rules_applied' => 'boolean',
        ];
    }

    /** Text the bank sends that the user may rewrite; a re-import or sync keeps the rewrite. */
    public const DETAIL_COLUMNS = ['name', 'merchant_name', 'payee', 'description'];

    /**
     * Insert or update rows from a bank, keyed by account and external uid. Rows the user
     * renamed keep their name, payee and description; everything else is refreshed.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $update
     */
    public static function upsertFromBank(array $rows, array $update): void
    {
        if ($rows === []) {
            return;
        }

        $edited = [];

        foreach (collect($rows)->groupBy('bank_account_id') as $accountId => $accountRows) {
            foreach (static::query()
                ->where('bank_account_id', $accountId)
                ->where('details_manually_set', true)
                ->whereIn('external_uid', $accountRows->pluck('external_uid')->all())
                ->pluck('external_uid') as $uid) {
                $edited[$accountId.'|'.$uid] = true;
            }
        }

        [$keep, $refresh] = collect($rows)->partition(fn (array $row): bool => isset($edited[$row['bank_account_id'].'|'.$row['external_uid']]));

        if ($refresh->isNotEmpty()) {
            static::query()->upsert($refresh->values()->all(), ['bank_account_id', 'external_uid'], $update);
        }

        if ($keep->isNotEmpty()) {
            static::query()->upsert($keep->values()->all(), ['bank_account_id', 'external_uid'], array_values(array_diff($update, self::DETAIL_COLUMNS)));
        }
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
