<?php

use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;

/**
 * Expense > Pension & Retirement Contributions, for money paid into a pension. Payments
 * out that sit in the income category "Pensions & Retirement Distributions" (money
 * received from a pension) move to it, since an outgoing payment can't be income.
 */
return new class extends Migration
{
    public function up(): void
    {
        User::query()->each(function (User $user): void {
            $category = Category::query()
                ->where('user_id', $user->id)
                ->whereNull('parent_id')
                ->where('type', 'expense')
                ->whereRaw('lower(name) = ?', ['pension & retirement contributions'])
                ->first();

            $category ??= Category::query()->create([
                'user_id' => $user->id,
                'parent_id' => null,
                'name' => 'Pension & Retirement Contributions',
                'type' => 'expense',
                'icon' => 'piggy-bank',
                'color' => 'violet',
            ]);

            $distributionIds = Category::query()
                ->where('user_id', $user->id)
                ->where('type', 'income')
                ->whereRaw('lower(name) = ?', ['pensions & retirement distributions'])
                ->pluck('id');

            if ($distributionIds->isEmpty()) {
                return;
            }

            BankTransaction::query()
                ->whereIn('category_id', $distributionIds)
                ->where('amount', '<', 0)
                ->update(['category_id' => $category->id]);
        });
    }

    public function down(): void
    {
        // It may already hold transactions; leave it.
    }
};
