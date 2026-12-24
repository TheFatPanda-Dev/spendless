<?php

namespace Tests\Feature\Banking;

use App\Actions\Categories\CreateDefaultMainCategories;
use App\Models\BankAccount;
use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\TransferMatch;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Transfers\TransferMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TransferMatchingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        app(CreateDefaultMainCategories::class)->handle($this->user);
    }

    public function test_a_single_same_day_pair_is_linked_and_both_become_transfers(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $nationwide = $this->account('Nationwide', 'GBP');
        $out = $this->transaction($barclays, -500, '2026-11-03', 'AVMEDOSKI A');
        $in = $this->transaction($nationwide, 500, '2026-11-03', 'AVMEDOSKI A');

        $result = app(TransferMatcher::class)->match($this->user);

        $this->assertSame(1, $result['linked']);
        $between = $this->category('Between My Accounts');

        foreach ([[$out, $in], [$in, $out]] as [$side, $other]) {
            $side->refresh();
            $this->assertSame($other->id, $side->transfer_partner_id);
            $this->assertSame($other->bank_account_id, $side->transfer_account_id);
            $this->assertSame($between->id, $side->category_id);
            $this->assertFalse($side->category_manually_set);
        }
    }

    public function test_pairs_two_or_three_days_apart_are_suggested_not_linked(): void
    {
        $out = $this->transaction($this->account('Barclays', 'GBP'), -200, '2026-11-03');
        $in = $this->transaction($this->account('Nationwide', 'GBP'), 200, '2026-11-06');

        $result = app(TransferMatcher::class)->match($this->user);

        $this->assertSame(['linked' => 0, 'suggested' => 1], $result);
        $this->assertNull($out->refresh()->transfer_partner_id);
        $this->assertDatabaseHas('transfer_matches', [
            'outgoing_transaction_id' => $out->id,
            'incoming_transaction_id' => $in->id,
            'status' => TransferMatch::STATUS_SUGGESTED,
        ]);
    }

    public function test_several_candidates_are_all_suggested(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $out = $this->transaction($barclays, -100, '2026-11-03');
        $this->transaction($this->account('Nationwide', 'GBP'), 100, '2026-11-03');
        $this->transaction($this->account('Monzo', 'GBP'), 100, '2026-11-03');

        $result = app(TransferMatcher::class)->match($this->user);

        $this->assertSame(['linked' => 0, 'suggested' => 2], $result);
        $this->assertNull($out->refresh()->transfer_partner_id);
    }

    public function test_spending_categorised_by_rule_is_not_linked_or_suggested(): void
    {
        $groceries = $this->category('Groceries');
        $this->transaction($this->account('Barclays', 'GBP'), -45.20, '2026-11-03', 'TESCO', $groceries->id);
        $this->transaction($this->account('Nationwide', 'GBP'), 45.20, '2026-11-03', 'Refund', $groceries->id);

        $this->assertSame(['linked' => 0, 'suggested' => 0], app(TransferMatcher::class)->match($this->user));
    }

    public function test_a_hand_chosen_category_is_only_suggested(): void
    {
        $gifts = Category::query()->where('user_id', $this->user->id)->where('type', 'expense')->first();
        $out = $this->transaction($this->account('Barclays', 'GBP'), -50, '2026-11-03', 'Friend', $gifts->id, manual: true);
        $this->transaction($this->account('Nationwide', 'GBP'), 50, '2026-11-03');

        $this->assertSame(['linked' => 0, 'suggested' => 1], app(TransferMatcher::class)->match($this->user));
        $this->assertSame($gifts->id, $out->refresh()->category_id);
    }

    public function test_different_currencies_in_one_bank_are_suggested_and_confirm_as_currency_exchange(): void
    {
        $connection = $this->connection('Revolut');
        $gbp = $this->account('Revolut GBP', 'GBP', $connection);
        $eur = $this->account('Revolut EUR', 'EUR', $connection);
        // 100 GBP at the fallback 1.17 EUR/GBP is 117 EUR; 115 is within 5%.
        $out = $this->transaction($gbp, -100, '2026-11-03', 'Exchanged to EUR');
        $in = $this->transaction($eur, 115, '2026-11-03', 'Exchanged from GBP');

        $result = app(TransferMatcher::class)->match($this->user);

        $this->assertSame(['linked' => 0, 'suggested' => 1], $result);

        $match = TransferMatch::query()->firstOrFail();

        $this->actingAs($this->user)
            ->post(route('transfers.confirm', $match))
            ->assertRedirect();

        $exchange = $this->category('Currency Exchange');
        $this->assertSame($in->id, $out->refresh()->transfer_partner_id);
        $this->assertSame($exchange->id, $out->category_id);
        $this->assertSame($exchange->id, $in->refresh()->category_id);
        $this->assertTrue($in->category_manually_set);
        $this->assertDatabaseCount('transfer_matches', 0);
    }

    public function test_different_currencies_far_apart_in_value_are_ignored(): void
    {
        $connection = $this->connection('Revolut');
        $this->transaction($this->account('Revolut GBP', 'GBP', $connection), -100, '2026-11-03');
        $this->transaction($this->account('Revolut EUR', 'EUR', $connection), 80, '2026-11-03');

        $this->assertSame(['linked' => 0, 'suggested' => 0], app(TransferMatcher::class)->match($this->user));
    }

    public function test_not_a_transfer_is_remembered(): void
    {
        $this->transaction($this->account('Barclays', 'GBP'), -200, '2026-11-03');
        $this->transaction($this->account('Nationwide', 'GBP'), 200, '2026-11-05');
        app(TransferMatcher::class)->match($this->user);

        $match = TransferMatch::query()->firstOrFail();

        $this->actingAs($this->user)->post(route('transfers.dismiss', $match))->assertRedirect();

        $this->assertSame(['linked' => 0, 'suggested' => 0], app(TransferMatcher::class)->match($this->user));
        $this->assertSame(TransferMatch::STATUS_DISMISSED, $match->refresh()->status);
    }

    public function test_choosing_the_account_in_the_editor_links_the_matching_transaction(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $nationwide = $this->account('Nationwide', 'GBP');
        $groceries = $this->category('Groceries');
        $out = $this->transaction($barclays, -300, '2026-11-03', 'AVMEDOSKI A', $groceries->id);
        // Two days later and categorised by hand: never linked on its own.
        $in = $this->transaction($nationwide, 300, '2026-11-05', 'From Barclays', $this->category('Salary')->id, manual: true);
        $between = $this->category('Between My Accounts');

        $this->actingAs($this->user)
            ->patch(route('accounts.transactions.update', [$barclays, $out]), [
                'category_id' => $between->id,
                'transfer_account_id' => $nationwide->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Transfer linked with the other account.');

        $this->assertSame($in->id, $out->refresh()->transfer_partner_id);
        $this->assertSame($out->id, $in->refresh()->transfer_partner_id);
        $this->assertSame($between->id, $in->category_id);
        $this->assertSame($nationwide->id, $out->transfer_account_id);
    }

    public function test_choosing_an_account_without_a_match_keeps_it_for_later(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $nationwide = $this->account('Nationwide', 'GBP');
        $out = $this->transaction($barclays, -300, '2026-11-03');
        $between = $this->category('Between My Accounts');

        $this->actingAs($this->user)
            ->patch(route('accounts.transactions.update', [$barclays, $out]), [
                'category_id' => $between->id,
                'transfer_account_id' => $nationwide->id,
            ])
            ->assertRedirect();

        $this->assertSame($nationwide->id, $out->refresh()->transfer_account_id);
        $this->assertNull($out->transfer_partner_id);

        // Nationwide syncs later; the named account makes it link.
        $in = $this->transaction($nationwide, 300, '2026-11-04', 'Payment received', $this->category('Salary')->id);
        app(TransferMatcher::class)->match($this->user);

        $this->assertSame($in->id, $out->refresh()->transfer_partner_id);
    }

    public function test_the_account_picker_rejects_someone_elses_account(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $out = $this->transaction($barclays, -300, '2026-11-03');
        $other = User::factory()->create();
        $foreign = $this->account('Theirs', 'GBP', $this->connection('Bank', $other));

        $this->actingAs($this->user)
            ->patch(route('accounts.transactions.update', [$barclays, $out]), [
                'category_id' => $this->category('Between My Accounts')->id,
                'transfer_account_id' => $foreign->id,
            ])
            ->assertSessionHasErrors('transfer_account_id');
    }

    public function test_unlinking_recategorises_and_is_not_linked_again(): void
    {
        $out = $this->transaction($this->account('Barclays', 'GBP'), -500, '2026-11-03');
        $in = $this->transaction($this->account('Nationwide', 'GBP'), 500, '2026-11-03');
        app(TransferMatcher::class)->match($this->user);

        $this->actingAs($this->user)
            ->delete(route('transfers.unlink', $out))
            ->assertRedirect();

        $this->assertNull($out->refresh()->transfer_partner_id);
        $this->assertNull($in->refresh()->transfer_partner_id);
        $this->assertNotSame($this->category('Between My Accounts')->id, $out->category_id);
        $this->assertSame(['linked' => 0, 'suggested' => 0], app(TransferMatcher::class)->match($this->user));
    }

    public function test_moving_a_linked_transfer_to_spending_unlinks_both_sides(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $out = $this->transaction($barclays, -500, '2026-11-03');
        $in = $this->transaction($this->account('Nationwide', 'GBP'), 500, '2026-11-03');
        app(TransferMatcher::class)->match($this->user);

        $this->actingAs($this->user)
            ->patch(route('accounts.transactions.update', [$barclays, $out]), [
                'category_id' => $this->category('Groceries')->id,
            ])
            ->assertRedirect();

        $this->assertNull($out->refresh()->transfer_partner_id);
        $this->assertNull($in->refresh()->transfer_partner_id);
    }

    public function test_other_users_cannot_answer_suggestions_or_unlink(): void
    {
        $out = $this->transaction($this->account('Barclays', 'GBP'), -200, '2026-11-03');
        $this->transaction($this->account('Nationwide', 'GBP'), 200, '2026-11-05');
        app(TransferMatcher::class)->match($this->user);
        $match = TransferMatch::query()->firstOrFail();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->post(route('transfers.confirm', $match))->assertForbidden();
        $this->actingAs($stranger)->post(route('transfers.dismiss', $match))->assertForbidden();
        $this->actingAs($stranger)->delete(route('transfers.unlink', $out))->assertForbidden();
    }

    public function test_activity_shows_links_and_transfers_to_confirm(): void
    {
        $barclays = $this->account('Barclays', 'GBP');
        $nationwide = $this->account('Nationwide', 'GBP');
        $this->transaction($barclays, -500, '2026-11-03');
        $this->transaction($nationwide, 500, '2026-11-03');
        $this->transaction($barclays, -80, '2026-11-10');
        $this->transaction($nationwide, 80, '2026-11-12');
        app(TransferMatcher::class)->match($this->user);

        $this->actingAs($this->user)
            ->get(route('activity.index', ['start_date' => '2026-11-01', 'end_date' => '2026-11-30']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('transferSuggestions', 1)
                ->where('transferSuggestions.0.outgoing.account', 'Barclays')
                ->where('transferSuggestions.0.incoming.account', 'Nationwide')
                ->has('transferAccounts', 2)
                ->where('transactions', fn ($transactions) => collect($transactions)
                    ->contains(fn ($row) => (float) $row['amount'] === -500.0
                        && $row['institution'] === 'Barclays'
                        && $row['transfer_account'] === 'Nationwide'
                        && $row['transfer_partner']['account'] === 'Nationwide')));
    }

    public function test_accounts_to_choose_from_carry_their_banks_logo(): void
    {
        $bank = $this->account('Barclays', 'GBP');
        $bank->connection->forceFill(['institution_logo' => 'https://example.com/barclays.png'])->save();
        $cash = $this->account('Pocket money', 'GBP');
        $cash->connection->forceFill(['provider' => 'manual'])->save();
        $expected = [
            ['id' => $bank->id, 'name' => 'Barclays', 'logo' => 'https://example.com/barclays.png', 'provider' => 'enable_banking'],
            ['id' => $cash->id, 'name' => 'Pocket money', 'logo' => null, 'provider' => 'manual'],
        ];

        foreach ([route('activity.index'), route('accounts.show', $bank)] as $url) {
            $this->actingAs($this->user)
                ->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('transferAccounts', $expected));
        }
    }

    private function category(string $name): Category
    {
        return Category::query()->where('user_id', $this->user->id)->get()
            ->firstOrFail(fn (Category $category): bool => $category->name === $name);
    }

    private function connection(string $bank, ?User $user = null): BankConnection
    {
        $user ??= $this->user;
        $wallet = Wallet::query()->create(['user_id' => $user->id, 'name' => $bank, 'type' => 'bank', 'currency' => 'GBP']);

        return BankConnection::query()->create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'provider' => 'enable_banking',
            'institution_name' => $bank,
            'aspsp_name' => $bank,
            'aspsp_country' => 'GB',
            'state' => 'state-'.uniqid(),
            'status' => 'connected',
            'authorized_at' => now(),
        ]);
    }

    private function account(string $name, string $currency, ?BankConnection $connection = null): BankAccount
    {
        $connection ??= $this->connection($name);

        return BankAccount::query()->create([
            'bank_connection_id' => $connection->id,
            'external_uid' => 'account-'.uniqid(),
            'name' => $name,
            'display_name' => $name,
            'currency' => $currency,
            'is_active' => true,
        ]);
    }

    private function transaction(BankAccount $account, float $amount, string $date, string $name = 'Transfer', ?int $categoryId = null, bool $manual = false): BankTransaction
    {
        return BankTransaction::query()->create([
            'bank_connection_id' => $account->bank_connection_id,
            'bank_account_id' => $account->id,
            'external_uid' => 'tx-'.uniqid('', true),
            'name' => $name,
            'amount' => $amount,
            'currency' => $account->currency,
            'date' => $date,
            'pending' => false,
            'category_id' => $categoryId,
            'category_manually_set' => $manual,
        ]);
    }
}
