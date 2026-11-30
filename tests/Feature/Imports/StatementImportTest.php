<?php

namespace Tests\Feature\Imports;

use App\Actions\Categories\CreateDefaultMainCategories;
use App\Actions\Wallets\CreateImportedAccount;
use App\Models\BankAccount;
use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StatementImportTest extends TestCase
{
    use RefreshDatabase;

    private const BARCLAYS = "Number,Date,Account,Amount,Subcategory,Memo\n"
        .",01/10/2026,20-00-00 12345678,-23.10,PAYMENT,SAINSBURYS S/MKT\n"
        .",02/10/2026,20-00-00 12345678,2500.00,DIRECTDEP,ACME LTD SALARY\n";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_statement_is_previewed_then_imported_into_a_new_account(): void
    {
        $user = User::factory()->create();
        $groceries = Category::query()->create(['user_id' => $user->id, 'name' => 'Groceries', 'type' => 'expense', 'icon' => 'shopping-basket', 'color' => 'green']);

        $token = $this->upload($user, 'barclays.csv', self::BARCLAYS);

        $this->actingAs($user)->get(route('imports.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('imports/preview')
                ->where('statement.format', 'barclays')
                ->where('statement.bank', 'Barclays')
                ->where('summary.new', 2)
                ->where('summary.updated', 0)
                ->where('target', 'new')
                ->has('rows', 2));

        $this->actingAs($user)->post(route('imports.confirm', $token), [
            'target' => 'new',
            'name' => 'Barclays Current',
            'institution' => 'Barclays',
            'currency' => 'GBP',
            'kind' => 'current',
            'balance' => '1000.00',
        ])->assertRedirect()->assertSessionHas('success', 'Imported 2 new transactions.');

        $account = BankAccount::query()->sole();
        $this->assertSame(BankConnection::PROVIDER_IMPORT, $account->connection->provider);
        $this->assertSame('Barclays', $account->connection->institution_name);
        $this->assertSame('GBP', $account->currency);
        $this->assertSame(1000.0, (float) $account->balances_encrypted['current']);
        $this->assertSame(2, $account->transactions()->count());
        $this->assertSame($groceries->id, $account->transactions()->where('amount', '<', 0)->sole()->category_id);
        $this->assertDatabaseHas('bank_statement_imports', ['bank_account_id' => $account->id, 'rows_added' => 2, 'format' => 'barclays']);
        Storage::disk('local')->assertDirectoryEmpty('imports/'.$user->id);
    }

    public function test_overlapping_statements_only_add_new_transactions(): void
    {
        $user = User::factory()->create();
        $account = $this->importNew($user, 'barclays.csv', self::BARCLAYS, balance: '1000');

        $token = $this->upload($user, 'barclays-2.csv', self::BARCLAYS.",03/10/2026,20-00-00 12345678,-5.00,PAYMENT,PRET A MANGER\n", $account);

        $this->actingAs($user)->get(route('imports.show', $token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('target', (string) $account->id)
                ->where('summary.new', 1)
                ->where('summary.updated', 2));

        $this->confirmInto($user, $token, $account)->assertSessionHas('success', 'Imported 1 new transaction (2 already there).');

        $this->assertSame(3, $account->transactions()->count());
        // No balance column: the new transaction is added to the known balance.
        $this->assertSame(995.0, (float) $account->fresh()->balances_encrypted['current']);
    }

    public function test_reimport_keeps_categories_chosen_by_hand(): void
    {
        $user = User::factory()->create();
        $account = $this->importNew($user, 'barclays.csv', self::BARCLAYS, balance: '0');
        $fun = Category::query()->create(['user_id' => $user->id, 'name' => 'Fun', 'type' => 'expense', 'icon' => 'party-popper', 'color' => 'pink']);
        $account->transactions()->where('amount', '<', 0)->update(['category_id' => $fun->id, 'category_manually_set' => true]);

        $this->confirmInto($user, $this->upload($user, 'again.csv', self::BARCLAYS, $account), $account);

        $this->assertSame($fun->id, $account->transactions()->where('amount', '<', 0)->sole()->category_id);
    }

    public function test_revolut_pending_payments_complete_and_cancelled_ones_disappear(): void
    {
        $user = User::factory()->create();
        $header = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n";

        $account = $this->importNew($user, 'revolut-1.csv', $header
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-01 10:00:00,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n"
            ."CARD_PAYMENT,Current,2026-10-03 18:20:00,,Pret A Manger,-4.50,0.00,GBP,PENDING,\n"
            ."CARD_PAYMENT,Current,2026-10-03 19:00:00,,Online shop,-30.00,0.00,GBP,PENDING,\n");

        $this->assertSame(3, $account->transactions()->count());
        $this->assertSame(2, $account->transactions()->where('pending', true)->count());

        $this->confirmInto($user, $this->upload($user, 'revolut-2.csv', $header
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-01 10:00:00,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n"
            ."CARD_PAYMENT,Current,2026-10-03 18:20:00,2026-10-04 08:00:00,Pret A Manger,-4.55,0.00,GBP,COMPLETED,983.05\n"
            ."CARD_PAYMENT,Current,2026-10-03 19:00:00,,Online shop,-30.00,0.00,GBP,REVERTED,\n", $account), $account);

        $this->assertSame(2, $account->transactions()->count());
        $pret = $account->transactions()->where('merchant_name', 'Pret A Manger')->sole();
        $this->assertSame('Card payment', $pret->name, "Revolut's type is the description");
        $this->assertFalse($pret->pending);
        $this->assertSame('-4.55', $pret->amount, 'Settled amount replaces the pending one');
        $this->assertSame(983.05, (float) $account->fresh()->balances_encrypted['current']);
    }

    public function test_an_older_statement_never_rolls_the_balance_back(): void
    {
        $user = User::factory()->create();
        $account = $this->importNew($user, 'recent.ofx', $this->ofx('20261017', '1500.00', [['A1', '20261015', '-10.00']]));

        $this->confirmInto($user, $this->upload($user, 'old.ofx', $this->ofx('20260930', '900.00', [['A0', '20260920', '-20.00']]), $account), $account);

        $account->refresh();
        $this->assertSame(1500.0, (float) $account->balances_encrypted['current']);
        $this->assertSame('2026-10-17', $account->balances_encrypted['as_of']);
        $this->assertSame(2, $account->transactions()->count());
    }

    public function test_column_mapping_is_remembered_for_the_account(): void
    {
        $user = User::factory()->create();
        $csv = "When,What,How much\n01/10/2026,Coffee,-2.50\n02/10/2026,Refund,10.00\n";
        $token = $this->upload($user, 'odd.csv', $csv);

        $this->actingAs($user)->get(route('imports.show', $token))
            ->assertInertia(fn (Assert $page) => $page->where('statement.needs_mapping', true));

        $this->actingAs($user)->patch(route('imports.mapping', $token), [
            'header_row' => 0, 'date' => 0, 'date_format' => 'd/m/Y', 'description' => [1], 'amount' => 2, 'flip_sign' => false,
        ])->assertRedirect(route('imports.show', $token));

        $this->actingAs($user)->get(route('imports.show', $token))
            ->assertInertia(fn (Assert $page) => $page->where('statement.needs_mapping', false)->where('summary.new', 2));

        $this->confirmNew($user, $token);
        $account = BankAccount::query()->sole();

        $next = $this->upload($user, 'odd-2.csv', $csv."03/10/2026,Lunch,-8.00\n", $account);

        $this->actingAs($user)->get(route('imports.show', $next))
            ->assertInertia(fn (Assert $page) => $page
                ->where('statement.needs_mapping', false)
                ->where('summary.new', 1)
                ->where('summary.updated', 2));
    }

    public function test_uploads_are_private_to_their_owner(): void
    {
        $owner = User::factory()->create();
        $token = $this->upload($owner, 'barclays.csv', self::BARCLAYS);

        $this->actingAs(User::factory()->create())->get(route('imports.show', $token))->assertNotFound();
        $this->actingAs(User::factory()->create())->post(route('imports.confirm', $token), ['target' => 'new'])->assertNotFound();
    }

    public function test_cannot_import_into_someone_elses_account(): void
    {
        $other = User::factory()->create();
        $otherAccount = $this->importNew($other, 'barclays.csv', self::BARCLAYS, balance: '0');
        $user = User::factory()->create();
        $token = $this->upload($user, 'barclays.csv', self::BARCLAYS);

        $this->actingAs($user)->post(route('imports.confirm', $token), ['target' => (string) $otherAccount->id])->assertForbidden();
        $this->assertSame(2, BankTransaction::query()->count());
    }

    public function test_unsupported_files_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('imports.store'), [
            'file' => UploadedFile::fake()->createWithContent('statement.pdf', '%PDF-1.4'),
        ])->assertSessionHasErrors('file');
    }

    public function test_a_multi_currency_revolut_file_fills_a_wallet_per_currency_and_links_exchanges(): void
    {
        $user = User::factory()->create();
        app(CreateDefaultMainCategories::class)->handle($user);
        $header = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n";
        $file = $header
            ."TOPUP,Current,2026-10-01 07:00:00,2026-10-01 07:00:01,Payment from John,1000.00,0.00,GBP,COMPLETED,1000.00\n"
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-02 08:00:11,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n"
            ."EXCHANGE,Current,2026-10-02 10:00:00,2026-10-02 10:00:00,Exchanged to EUR,-100.00,0.00,GBP,COMPLETED,887.60\n"
            ."EXCHANGE,Current,2026-10-02 10:00:00,2026-10-02 10:00:00,Exchanged to EUR,115.00,0.00,EUR,COMPLETED,115.00\n"
            ."CARD_PAYMENT,Current,2026-10-03 12:00:00,2026-10-04 08:00:00,Cafe Paris,-15.00,0.00,EUR,COMPLETED,100.00\n"
            ."CARD_PAYMENT,Current,2026-10-04 12:00:00,2026-10-05 08:00:00,Bodega,-20.00,0.00,USD,COMPLETED,-20.00\n";

        // Revolut EUR already exists from an earlier import; USD does not.
        $eur = app(CreateImportedAccount::class)($user, ['name' => 'Revolut EUR', 'currency' => 'EUR', 'kind' => 'current', 'institution' => 'Revolut']);

        $token = $this->upload($user, 'revolut-all.csv', $file);

        $this->actingAs($user)->get(route('imports.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.currency', 'GBP')
                ->where('summary.new', 3)
                ->where('summary.skipped', 0)
                ->where('statement.closing_balance', 887.6)
                ->where('suggestion.name', 'Revolut GBP')
                ->has('others', 2)
                ->where('others.0.currency', 'EUR')
                ->where('others.0.account.id', $eur->id)
                ->where('others.0.new', 2)
                ->where('others.0.closing_balance', 100)
                ->where('others.1.currency', 'USD')
                ->where('others.1.account', null)
                ->where('others.1.new_name', 'Revolut USD'));

        $this->actingAs($user)->post(route('imports.confirm', $token), [
            'target' => 'new',
            'name' => 'Revolut GBP',
            'institution' => 'Revolut',
            'currency' => 'GBP',
            'kind' => 'current',
        ])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Imported 3 new transactions, and 2 into Revolut EUR, 1 into Revolut USD.');

        $gbp = BankAccount::query()->where('name', 'Revolut GBP')->sole();
        $usd = BankAccount::query()->where('name', 'Revolut USD')->sole();
        $this->assertSame('USD', $usd->currency);
        $this->assertSame(['GBP'], $gbp->transactions()->distinct()->pluck('currency')->all());
        $this->assertSame(3, $gbp->transactions()->count());
        $this->assertSame(2, $eur->transactions()->count());
        $this->assertSame(1, $usd->transactions()->count());
        $this->assertSame(887.6, (float) $gbp->fresh()->balances_encrypted['current']);
        $this->assertSame(100.0, (float) $eur->fresh()->balances_encrypted['current']);

        $out = $gbp->transactions()->where('amount', -100)->sole();
        $in = $eur->transactions()->where('amount', 115)->sole();
        $exchange = Category::query()->where('user_id', $user->id)->where('name', 'Currency Exchange')->sole();
        $this->assertSame($in->id, $out->transfer_partner_id);
        $this->assertSame($out->id, $in->transfer_partner_id);
        $this->assertSame($exchange->id, $out->category_id);
        $this->assertSame($exchange->id, $in->category_id);

        // The same file again adds nothing and keeps the link.
        $again = $this->upload($user, 'revolut-all.csv', $file, $gbp);
        $this->confirmInto($user, $again, $gbp)
            ->assertSessionHas('success', 'Imported 0 new transactions (3 already there), and 0 into Revolut EUR, 0 into Revolut USD.');
        $this->assertSame(6, BankTransaction::query()->count());
        $this->assertSame($in->id, $out->refresh()->transfer_partner_id);
    }

    public function test_reimporting_a_multi_currency_file_corrects_balances_copied_from_another_currency(): void
    {
        $user = User::factory()->create();
        $header = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n";
        // Before the split, every wallet got the file's latest balance (here the GBP one).
        $eur = app(CreateImportedAccount::class)($user, ['name' => 'Revolut - EUR', 'currency' => 'EUR', 'kind' => 'current', 'institution' => 'Revolut']);
        $eur->forceFill(['balances_encrypted' => ['current' => 59.5, 'available' => 59.5, 'as_of' => '2026-10-05']])->save();
        $gbp = app(CreateImportedAccount::class)($user, ['name' => 'Revolut - GBP', 'currency' => 'GBP', 'kind' => 'current', 'institution' => 'Revolut Ltd.']);
        $gbp->forceFill(['balances_encrypted' => ['current' => 59.5, 'available' => 59.5, 'as_of' => '2026-10-05']])->save();

        $this->confirmInto($user, $this->upload($user, 'revolut-all.csv', $header
            ."CARD_PAYMENT,Current,2026-10-02 12:00:00,2026-10-03 08:00:00,Cafe Paris,-15.00,0.00,EUR,COMPLETED,360.72\n"
            ."CARD_PAYMENT,Current,2026-10-05 12:00:00,2026-10-05 13:00:00,Tesco,-10.00,0.00,GBP,COMPLETED,59.50\n", $gbp), $gbp);

        $this->assertSame(360.72, (float) $eur->fresh()->balances_encrypted['current'], '"Revolut Ltd." and "Revolut" are the same bank');
        $this->assertSame(59.5, (float) $gbp->fresh()->balances_encrypted['current']);
        $this->assertSame(1, $eur->transactions()->count());
    }

    public function test_a_new_imported_wallet_reuses_the_bank_name_the_user_already_has(): void
    {
        $user = User::factory()->create();
        app(CreateImportedAccount::class)($user, ['name' => 'Revolut - EUR', 'currency' => 'EUR', 'kind' => 'current', 'institution' => 'Revolut']);

        $gbp = app(CreateImportedAccount::class)($user, ['name' => 'Revolut - GBP', 'currency' => 'GBP', 'kind' => 'current', 'institution' => 'Revolut Ltd.']);
        $other = app(CreateImportedAccount::class)($user, ['name' => 'Monzo', 'currency' => 'GBP', 'kind' => 'current', 'institution' => 'Monzo Bank Limited']);

        $this->assertSame('Revolut', $gbp->connection->institution_name);
        $this->assertSame('Monzo Bank', $other->connection->institution_name);
    }

    public function test_other_accounts_in_a_file_can_be_left_out_or_named(): void
    {
        $user = User::factory()->create();
        $header = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n";
        $token = $this->upload($user, 'revolut-all.csv', $header
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-02 08:00:11,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n"
            ."CARD_PAYMENT,Current,2026-10-03 12:00:00,2026-10-04 08:00:00,Cafe Paris,-15.00,0.00,EUR,COMPLETED,100.00\n"
            ."CARD_PAYMENT,Current,2026-10-04 12:00:00,2026-10-05 08:00:00,Bodega,-20.00,0.00,USD,COMPLETED,-20.00\n");

        $this->actingAs($user)->post(route('imports.confirm', $token), [
            'target' => 'new',
            'name' => 'Revolut GBP',
            'institution' => 'Revolut',
            'currency' => 'GBP',
            'kind' => 'current',
            'others' => [
                'EUR' => ['import' => true, 'name' => 'Revolut Euro'],
                'USD' => ['import' => false, 'name' => 'Revolut USD'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Imported 1 new transaction, and 1 into Revolut Euro.');

        $this->assertSame(['Revolut Euro', 'Revolut GBP'], BankAccount::query()->orderBy('name')->pluck('name')->all());
        $this->assertSame('EUR', BankAccount::query()->where('name', 'Revolut Euro')->value('currency'));
        $this->assertSame(0, BankTransaction::query()->where('currency', 'USD')->count());
    }

    public function test_importing_from_any_revolut_wallet_updates_current_and_savings_accounts(): void
    {
        $user = User::factory()->create();
        $eur = app(CreateImportedAccount::class)($user, ['name' => 'Revolut - EUR', 'currency' => 'EUR', 'kind' => 'current', 'institution' => 'Revolut']);
        $gbp = app(CreateImportedAccount::class)($user, ['name' => 'Revolut - GBP', 'currency' => 'GBP', 'kind' => 'current', 'institution' => 'Revolut']);
        $header = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n";
        $token = $this->upload($user, 'revolut-all.csv', $header
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-02 08:00:11,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n"
            ."TRANSFER,Current,2026-10-02 11:00:00,2026-10-02 11:00:00,To Savings,-100.00,0.00,GBP,COMPLETED,887.60\n"
            ."TRANSFER,Savings,2026-10-02 11:00:00,2026-10-02 11:00:00,From Current,100.00,0.00,GBP,COMPLETED,600.00\n"
            ."CARD_PAYMENT,Current,2026-10-03 12:00:00,2026-10-04 08:00:00,Cafe Paris,-15.00,0.00,EUR,COMPLETED,100.00\n", $eur);

        $this->actingAs($user)->get(route('imports.show', $token))
            ->assertInertia(fn (Assert $page) => $page
                ->where('target', (string) $eur->id)
                ->where('summary.new', 1)
                ->has('others', 2)
                ->where('others.0.key', 'GBP')
                ->where('others.0.account.id', $gbp->id)
                ->where('others.1.key', 'GBP-savings')
                ->where('others.1.product', 'Savings')
                ->where('others.1.account', null)
                ->where('others.1.new_name', 'Revolut Savings GBP'));

        $this->confirmInto($user, $token, $eur)
            ->assertSessionHas('success', 'Imported 1 new transaction, and 2 into Revolut - GBP, 1 into Revolut Savings GBP.');

        $savings = BankAccount::query()->where('name', 'Revolut Savings GBP')->sole();
        $this->assertSame('savings', $savings->subtype);
        $this->assertSame(600.0, (float) $savings->balances_encrypted['current']);
        $this->assertSame(887.6, (float) $gbp->fresh()->balances_encrypted['current']);
        $this->assertSame(100.0, (float) $eur->fresh()->balances_encrypted['current']);

        // Next time the savings wallet is found again, from whichever wallet the import starts.
        $again = $this->upload($user, 'revolut-all.csv', $header
            ."TRANSFER,Savings,2026-10-02 11:00:00,2026-10-02 11:00:00,From Current,100.00,0.00,GBP,COMPLETED,600.00\n"
            ."CARD_PAYMENT,Current,2026-10-03 12:00:00,2026-10-04 08:00:00,Cafe Paris,-15.00,0.00,EUR,COMPLETED,100.00\n", $gbp);
        $this->actingAs($user)->get(route('imports.show', $again))
            ->assertInertia(fn (Assert $page) => $page
                ->where('others.0.account.id', $savings->id)
                ->where('others.1.account.id', $eur->id));
    }

    public function test_reimport_keeps_names_the_user_rewrote(): void
    {
        $user = User::factory()->create();
        $header = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n";
        $account = $this->importNew($user, 'revolut-1.csv', $header
            ."CARD_PAYMENT,Current,2026-10-03 18:20:00,,Pret A Manger,-4.50,0.00,GBP,PENDING,\n"
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-01 10:00:00,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n");
        $pret = $account->transactions()->where('merchant_name', 'Pret A Manger')->sole();

        $this->actingAs($user)->patch(route('accounts.transactions.update', [$account, $pret]), [
            'name' => 'Lunch with Sam',
            'merchant_name' => 'Pret',
        ])->assertRedirect();

        $this->confirmInto($user, $this->upload($user, 'revolut-2.csv', $header
            ."CARD_PAYMENT,Current,2026-10-03 18:20:00,2026-10-04 08:00:00,Pret A Manger,-4.55,0.00,GBP,COMPLETED,983.05\n"
            ."CARD_PAYMENT,Current,2026-10-01 09:15:02,2026-10-01 10:00:00,Tesco,-12.40,0.00,GBP,COMPLETED,987.60\n", $account), $account);

        $pret->refresh();
        $this->assertSame('Lunch with Sam', $pret->name);
        $this->assertSame('Pret', $pret->merchant_name);
        $this->assertSame('-4.55', $pret->amount, 'Bank fields still update');
        $this->assertFalse($pret->pending);
        $this->assertSame('Card payment', $account->transactions()->where('merchant_name', 'Tesco')->sole()->name);
    }

    private function upload(User $user, string $name, string $contents, ?BankAccount $account = null): string
    {
        $response = $this->actingAs($user)->post(route('imports.store'), [
            'file' => UploadedFile::fake()->createWithContent($name, $contents),
            'account_id' => $account?->id,
        ]);

        $response->assertRedirect();

        return basename((string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    private function importNew(User $user, string $name, string $contents, ?string $balance = null): BankAccount
    {
        $this->confirmNew($user, $this->upload($user, $name, $contents), $balance);

        return BankAccount::query()->latest('id')->firstOrFail();
    }

    private function confirmNew(User $user, string $token, ?string $balance = null): TestResponse
    {
        return $this->actingAs($user)->post(route('imports.confirm', $token), [
            'target' => 'new',
            'name' => 'Imported',
            'currency' => 'GBP',
            'kind' => 'current',
            'balance' => $balance,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function confirmInto(User $user, string $token, BankAccount $account): TestResponse
    {
        return $this->actingAs($user)->post(route('imports.confirm', $token), [
            'target' => (string) $account->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    /**
     * @param  list<array{string, string, string}>  $transactions  [fitid, date, amount]
     */
    private function ofx(string $balanceDate, string $balance, array $transactions): string
    {
        $rows = implode("\n", array_map(
            fn (array $t): string => "<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>{$t[1]}<TRNAMT>{$t[2]}<FITID>{$t[0]}<NAME>Shop {$t[0]}</STMTTRN>",
            $transactions,
        ));

        return "OFXHEADER:100\nDATA:OFXSGML\n\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><CURDEF>GBP<BANKACCTFROM><ACCTID>12345678</BANKACCTFROM>\n"
            ."<BANKTRANLIST>\n{$rows}\n</BANKTRANLIST>\n<LEDGERBAL><BALAMT>{$balance}<DTASOF>{$balanceDate}</LEDGERBAL></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
    }
}
