<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-30 10:00:00');
    }

    public function test_payments_under_subscriptions_group_by_payee_and_start_on_the_first_payment(): void
    {
        [$user, $account] = $this->owner();
        [$subscriptions, $streaming] = $this->subscriptionCategories($user);
        $groceries = $this->category($user, 'Groceries');

        $this->transaction($account, 'NETFLIX.COM 4471', -12.99, $streaming, '2026-09-03');
        $this->transaction($account, 'Netflix.com 9012', -12.99, $streaming, '2026-10-03');
        $this->transaction($account, 'Netflix.com 1188', -13.99, $streaming, '2026-11-03');
        $this->transaction($account, 'Gym membership', -35, $subscriptions, '2026-11-12');
        $this->transaction($account, 'Hofer', -40, $groceries, '2026-11-12');

        $this->actingAs($user)->get(route('subscriptions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('subscriptions/index')
                ->has('subscriptions', 2)
                ->where('subscriptions.0.name', 'Gym membership')
                ->where('subscriptions.0.starts_on', '2026-11-12')
                ->where('subscriptions.1.name', 'Netflix.com')
                ->where('subscriptions.1.key', 'netflix com')
                ->where('subscriptions.1.payments', 3)
                ->where('subscriptions.1.amount', 13.99)
                ->where('subscriptions.1.starts_on', '2026-09-03')
                ->where('subscriptions.1.last_paid_on', '2026-11-03')
                ->where('subscriptions.1.ends_on', null)
                ->where('subscriptionsMissingEnd', 2));
    }

    public function test_adding_an_end_date_clears_the_menu_warning(): void
    {
        [$user, $account] = $this->owner();
        [, $streaming] = $this->subscriptionCategories($user);
        $this->transaction($account, 'Spotify', -10.99, $streaming, '2026-06-20');

        $this->actingAs($user)->put(route('subscriptions.update'), [
            'key' => 'spotify',
            'starts_on' => '2026-06-20',
            'ends_on' => '2026-10-31',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Subscription saved.');

        $saved = Subscription::query()->where('user_id', $user->id)->sole();
        $this->assertNull($saved->starts_on, 'The first payment stays the default start.');
        $this->assertSame('2026-10-31', $saved->ends_on->toDateString());

        $this->actingAs($user)->get(route('subscriptions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('subscriptions.0.ends_on', '2026-10-31')
                ->where('subscriptions.0.ended', true)
                ->where('subscriptionsMissingEnd', 0));

        // Every page carries the warning count for the menu.
        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('subscriptionsMissingEnd', 0));
    }

    public function test_the_start_date_can_be_moved_and_the_end_cannot_come_before_it(): void
    {
        [$user, $account] = $this->owner();
        [, $streaming] = $this->subscriptionCategories($user);
        $this->transaction($account, 'Spotify', -10.99, $streaming, '2026-06-20');

        $this->actingAs($user)->put(route('subscriptions.update'), [
            'key' => 'spotify',
            'starts_on' => '2026-06-01',
            'ends_on' => '2026-05-01',
        ])->assertSessionHasErrors('ends_on');

        $this->actingAs($user)->put(route('subscriptions.update'), [
            'key' => 'spotify',
            'starts_on' => '2026-06-01',
            'ends_on' => null,
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('subscriptions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('subscriptions.0.starts_on', '2026-06-01')
                ->where('subscriptionsMissingEnd', 1));
    }

    public function test_marking_a_subscription_ongoing_clears_the_menu_warning(): void
    {
        [$user, $account] = $this->owner();
        [, $streaming] = $this->subscriptionCategories($user);
        $this->transaction($account, 'Netflix', -12.99, $streaming, '2026-09-03');
        $this->transaction($account, 'Spotify', -10.99, $streaming, '2026-06-20');

        $this->actingAs($user)->put(route('subscriptions.update'), [
            'key' => 'netflix',
            'starts_on' => '2026-09-03',
            'ends_on' => null,
            'ongoing' => true,
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('subscriptions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('subscriptions.0.name', 'Netflix')
                ->where('subscriptions.0.ongoing', true)
                ->where('subscriptions.1.ongoing', false)
                ->where('subscriptionsMissingEnd', 1));

        // An end date wins over ongoing.
        $this->actingAs($user)->put(route('subscriptions.update'), [
            'key' => 'netflix',
            'starts_on' => '2026-09-03',
            'ends_on' => '2027-01-31',
            'ongoing' => true,
        ])->assertSessionHasNoErrors();

        $this->assertFalse(Subscription::query()->where('key', 'netflix')->sole()->ongoing);
    }

    public function test_only_my_own_subscriptions_can_be_changed(): void
    {
        [$user, $account] = $this->owner();
        [, $streaming] = $this->subscriptionCategories($user);
        $this->transaction($account, 'Spotify', -10.99, $streaming, '2026-06-20');

        [$stranger] = $this->owner();
        $this->subscriptionCategories($stranger);

        $this->actingAs($stranger)->put(route('subscriptions.update'), [
            'key' => 'spotify',
            'starts_on' => '2026-06-20',
            'ends_on' => '2026-10-31',
        ])->assertNotFound();

        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_without_a_subscriptions_category_the_page_is_empty(): void
    {
        [$user, $account] = $this->owner();
        $this->transaction($account, 'Netflix', -12.99, $this->category($user, 'Entertainment'), '2026-11-03');

        $this->actingAs($user)->get(route('subscriptions.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('subscriptions', 0)
                ->where('subscriptionsMissingEnd', 0));
    }

    /**
     * @return array{0: Category, 1: Category}
     */
    private function subscriptionCategories(User $user): array
    {
        $main = $this->category($user, 'Subscriptions');
        $streaming = Category::query()->create(['user_id' => $user->id, 'parent_id' => $main->id, 'name' => 'Streaming', 'type' => 'expense', 'icon' => 'tv', 'color' => 'indigo']);

        return [$main, $streaming];
    }

    /**
     * @return array{0: User, 1: BankAccount}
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

    private function category(User $user, string $name): Category
    {
        return Category::query()->create(['user_id' => $user->id, 'name' => $name, 'type' => 'expense', 'icon' => 'repeat', 'color' => 'indigo']);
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
