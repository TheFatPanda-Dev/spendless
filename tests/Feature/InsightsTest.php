<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use RefreshDatabase;

    private const MONTH = ['start_date' => '2026-11-01', 'end_date' => '2026-11-30'];

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('insights.index'))->assertRedirect(route('login'));
    }

    public function test_an_empty_month_still_has_every_chart(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('insights.index', self::MONTH))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('insights/index')
                ->where('totals.spent', 0)
                ->has('categories', 0)
                ->has('daily', 30)
                ->has('trend', 6)
                ->has('weekdays', 7)
                ->has('merchants', 0)
                ->has('biggest', 0));
    }

    public function test_insights_break_the_month_down_and_compare_it_with_the_last(): void
    {
        [$user, $account] = $this->owner();
        $groceries = $this->category($user, 'Groceries');
        $dining = $this->category($user, 'Food & Drink');
        $salary = $this->category($user, 'Wages & Salary', 'income');
        $between = $this->category($user, 'Between My Accounts', 'transfer');

        $this->transaction($account, 'Hofer', -100, $groceries, '2026-11-02');
        $this->transaction($account, 'Hofer', -50, $groceries, '2026-11-09');
        $this->transaction($account, 'Gostilna', -80, $dining, '2026-11-03');
        $this->transaction($account, 'Salary', 2000, $salary, '2026-11-01');
        $this->transaction($account, 'To savings', -500, $between, '2026-11-04');
        $this->transaction($account, 'Hofer', -120, $groceries, '2026-10-15');
        $this->transaction($account, 'Salary', 1800, $salary, '2026-10-01');
        $this->transaction($account, 'Hofer', -40, $groceries, '2026-06-20');

        $this->actingAs($user)->get(route('insights.index', self::MONTH))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('insights/index')
                ->where('totals.spent', 230)
                ->where('totals.income', 2000)
                ->where('totals.net', 1770)
                ->where('totals.previous_spent', 120)
                ->where('totals.compared_so_far', false)
                ->where('totals.expenses', 3)
                ->where('categories.0.name', 'Groceries')
                ->where('categories.0.amount', 150)
                ->where('categories.0.previous', 120)
                ->where('categories.1.name', 'Food & Drink')
                ->where('daily.1.cumulative', 100)
                ->where('daily.2.cumulative', 180)
                ->where('daily.14.previous_cumulative', 120)
                ->where('trend.0.month', '2026-06-01')
                ->where('trend.0.spent', 40)
                ->where('trend.4.income', 1800)
                ->where('trend.5.spent', 230)
                ->where('merchants.0.name', 'Hofer')
                ->where('merchants.0.amount', 150)
                ->where('merchants.0.count', 2)
                ->where('biggest.0.name', 'Hofer')
                ->where('biggest.0.amount', 100)
                ->where('weekdays.0.amount', 230 - 80)
                ->where('weekdays.0.days', 5));
    }

    public function test_each_category_splits_into_its_subcategories(): void
    {
        [$user, $account] = $this->owner();
        $food = $this->category($user, 'Food & Drink');
        $restaurants = $this->category($user, 'Restaurants', 'expense', $food);
        $coffee = $this->category($user, 'Coffee', 'expense', $food);
        $espresso = $this->category($user, 'Espresso Bars', 'expense', $coffee);
        $housing = $this->category($user, 'Housing');

        $this->transaction($account, 'Gostilna', -60, $restaurants, '2026-11-02');
        $this->transaction($account, 'Starbucks', -5, $coffee, '2026-11-03');
        $this->transaction($account, 'Bar', -3, $espresso, '2026-11-04');
        $this->transaction($account, 'Food', -12, $food, '2026-11-05');
        $this->transaction($account, 'Gostilna', -20, $restaurants, '2026-10-05');
        $this->transaction($account, 'Rent', -500, $housing, '2026-11-01');

        $this->actingAs($user)->get(route('insights.index', self::MONTH))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('categories.0.name', 'Housing')
                ->where('categories.0.children', [])
                ->where('categories.1.name', 'Food & Drink')
                ->where('categories.1.amount', 80)
                ->has('categories.1.children', 3)
                ->where('categories.1.children.0.name', 'Restaurants')
                ->where('categories.1.children.0.id', $restaurants->id)
                ->where('categories.1.children.0.amount', 60)
                ->where('categories.1.children.0.previous', 20)
                ->where('categories.1.children.1.name', 'General')
                ->where('categories.1.children.1.id', null)
                ->where('categories.1.children.1.amount', 12)
                ->where('categories.1.children.2.name', 'Coffee')
                ->where('categories.1.children.2.amount', 8));
    }

    public function test_a_month_under_way_is_compared_with_the_same_days_of_last_month(): void
    {
        Carbon::setTestNow('2026-11-05 12:00:00');

        try {
            [$user, $account] = $this->owner();
            $groceries = $this->category($user, 'Groceries');
            $this->transaction($account, 'Hofer', -60, $groceries, '2026-11-02');
            $this->transaction($account, 'Hofer', -40, $groceries, '2026-10-03');
            $this->transaction($account, 'Spar', -300, $groceries, '2026-10-20');

            $this->actingAs($user)->get(route('insights.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('totals.spent', 60)
                    ->where('totals.previous_spent', 40)
                    ->where('totals.compared_so_far', true)
                    ->where('totals.days_so_far', 5)
                    ->where('totals.per_day', 12)
                    ->where('daily.4.cumulative', 60)
                    ->where('daily.5.cumulative', null));
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * @return array{User, BankAccount}
     */
    private function owner(): array
    {
        $user = User::factory()->create();
        $wallet = Wallet::query()->create(['user_id' => $user->id, 'name' => 'Current', 'type' => 'cash', 'currency' => 'EUR']);
        $connection = BankConnection::query()->create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'provider' => BankConnection::PROVIDER_MANUAL,
            'institution_name' => 'Current',
            'aspsp_name' => 'Current',
            'aspsp_country' => 'ZZ',
            'state' => 'state-'.uniqid(),
            'status' => BankConnection::STATUS_CONNECTED,
        ]);

        return [$user, BankAccount::query()->create([
            'bank_connection_id' => $connection->id,
            'external_uid' => 'manual-'.uniqid(),
            'name' => 'Current',
            'display_name' => 'Current',
            'currency' => 'EUR',
            'balances_encrypted' => ['current' => 0, 'available' => 0],
            'is_active' => true,
        ])];
    }

    private function category(User $user, string $name, string $type = 'expense', ?Category $parent = null): Category
    {
        return Category::query()->create(['user_id' => $user->id, 'parent_id' => $parent?->id, 'name' => $name, 'type' => $type, 'icon' => 'package', 'color' => 'slate']);
    }

    private function transaction(BankAccount $account, string $name, float $amount, Category $category, string $date): BankTransaction
    {
        return BankTransaction::query()->create([
            'bank_connection_id' => $account->bank_connection_id,
            'bank_account_id' => $account->id,
            'category_id' => $category->id,
            'category_manually_set' => true,
            'external_uid' => 'tx-'.uniqid(),
            'merchant_name' => $name,
            'name' => $name,
            'amount' => $amount,
            'currency' => 'EUR',
            'date' => $date,
            'pending' => false,
        ]);
    }
}
