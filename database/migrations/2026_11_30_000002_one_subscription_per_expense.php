<?php

use App\Models\BankTransaction;
use App\Models\User;
use App\Services\Reports\MonthlySpending;
use App\Support\Text\SearchText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every expense under Subscriptions is now its own subscription (one seller can sell
 * many different services), instead of one per payee. Dates already set on a payee
 * are copied to each of its payments. Also records when each end-date reminder went out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('bank_transaction_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('week_reminder_sent_at')->nullable();
            $table->timestamp('three_day_reminder_sent_at')->nullable();
        });

        $now = now();

        DB::table('subscriptions')->whereNull('bank_transaction_id')->orderBy('id')->get()
            ->groupBy('user_id')
            ->each(function ($rows, $userId) use ($now): void {
                $user = User::query()->find($userId);

                if ($user === null) {
                    return;
                }

                $byKey = $rows->keyBy('key');

                BankTransaction::query()
                    ->whereIn('bank_account_id', MonthlySpending::accountIds($user))
                    ->where('amount', '<', 0)
                    ->get(['id', 'merchant_name', 'payee', 'name'])
                    ->each(function (BankTransaction $transaction) use ($byKey, $userId, $now): void {
                        $row = $byKey->get($this->payeeKey($transaction));

                        if ($row === null) {
                            return;
                        }

                        DB::table('subscriptions')->insert([
                            'user_id' => $userId,
                            // Placeholder until the column is dropped below; unique per user.
                            'key' => 'transaction-'.$transaction->id,
                            'bank_transaction_id' => $transaction->id,
                            'starts_on' => $row->starts_on,
                            'ends_on' => $row->ends_on,
                            'ongoing' => $row->ongoing,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    });
            });

        DB::table('subscriptions')->whereNull('bank_transaction_id')->orWhere('key', 'not like', 'transaction-%')->delete();

        // MySQL's user_id foreign key leans on the unique index being dropped: give it its own.
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'key']);
            $table->dropColumn('key');
            $table->unique('bank_transaction_id');
        });
    }

    /**
     * How payees were grouped before: the label without per-charge reference numbers.
     */
    private function payeeKey(BankTransaction $transaction): string
    {
        $label = '';

        foreach ([$transaction->merchant_name, $transaction->payee, $transaction->name] as $value) {
            if (is_string($value) && trim($value) !== '') {
                $label = trim($value);
                break;
            }
        }

        return (string) str(SearchText::normalize($label))->replaceMatches('/\b\S*\d\S*\b/u', ' ')->squish()->limit(120, '');
    }

    public function down(): void
    {
        // Per-expense dates can't be folded back into one per payee.
    }
};
