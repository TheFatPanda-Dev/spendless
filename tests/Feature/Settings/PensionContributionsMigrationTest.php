<?php

namespace Tests\Feature\Settings;

use App\Actions\Categories\CreateDefaultMainCategories;
use App\Models\BankAccount;
use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PensionContributionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_outgoing_pension_payments_move_from_the_income_category(): void
    {
        $user = User::factory()->create();
        app(CreateDefaultMainCategories::class)->handle($user);
        Category::query()->where('user_id', $user->id)
            ->whereRaw('lower(name) = ?', ['pension & retirement contributions'])->delete();
        $distributions = Category::query()->where('user_id', $user->id)
            ->where('name', 'Pensions & Retirement Distributions')->sole();
        $account = $this->account($user);
        $paidIn = $this->transaction($account, 'PENSIONBEE DDCLEAR', -100, $distributions);
        $received = $this->transaction($account, 'ZPIZ POKOJNINA', 800, $distributions);

        $migration = require database_path('migrations/2026_11_30_000004_add_pension_contributions_category.php');
        $migration->up();

        $contributions = Category::query()->where('user_id', $user->id)
            ->where('name', 'Pension & Retirement Contributions')->sole();
        $this->assertSame('expense', $contributions->type);
        $this->assertSame($contributions->id, $paidIn->fresh()->category_id);
        $this->assertSame($distributions->id, $received->fresh()->category_id);
    }

    private function account(User $user, string $name = 'Current'): BankAccount
    {
        $wallet = Wallet::query()->create(['user_id' => $user->id, 'name' => $name, 'type' => 'cash', 'currency' => 'EUR']);
        $connection = BankConnection::query()->create([
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'provider' => BankConnection::PROVIDER_MANUAL,
            'institution_name' => $name,
            'aspsp_name' => $name,
            'aspsp_country' => 'ZZ',
            'state' => 'state-'.uniqid(),
            'status' => BankConnection::STATUS_CONNECTED,
        ]);

        return BankAccount::query()->create([
            'bank_connection_id' => $connection->id,
            'external_uid' => 'manual-'.uniqid(),
            'name' => $name,
            'display_name' => $name,
            'currency' => 'EUR',
            'balances_encrypted' => ['current' => 0, 'available' => 0],
            'is_active' => true,
        ]);
    }

    private function transaction(BankAccount $account, string $merchant, float $amount, ?Category $category = null, string $currency = 'EUR'): BankTransaction
    {
        return BankTransaction::query()->create([
            'bank_connection_id' => $account->bank_connection_id,
            'bank_account_id' => $account->id,
            'category_id' => $category?->id,
            'category_manually_set' => $category !== null,
            'external_uid' => 'tx-'.uniqid(),
            'merchant_name' => $merchant,
            'name' => $merchant,
            'amount' => $amount,
            'currency' => $currency,
            'date' => now()->toDateString(),
            'pending' => false,
        ]);
    }
}
