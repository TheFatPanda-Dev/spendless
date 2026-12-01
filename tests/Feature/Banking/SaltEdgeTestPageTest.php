<?php

namespace Tests\Feature\Banking;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\SaltEdgeTestCallback;
use App\Models\SaltEdgeTestCustomer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaltEdgeTestPageTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://www.saltedge.com/api/v6';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.saltedge.base_url' => self::BASE,
            'services.saltedge.app_id' => 'app-id',
            'services.saltedge.secret' => 'secret',
            'services.saltedge.private_key_path' => null,
            'services.saltedge.callback_public_key_path' => null,
            'services.saltedge.history_days' => 90,
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    public function test_only_admins_can_open_the_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('saltedge-test.index'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('saltedge-test.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('banking/saltedge-test')
                ->where('configured', true)
                ->where('customer', null)
                ->where('callbackUrls.0.url', url('/callbacks/saltedge/success'))
                ->where('returnUrl', url('/saltedge-test/return')));
    }

    public function test_creating_a_customer_sends_app_id_and_secret(): void
    {
        $admin = $this->admin();
        Http::fake([self::BASE.'/customers' => Http::response(['data' => ['customer_id' => '9001', 'identifier' => 'x']])]);

        $this->actingAs($admin)->post(route('saltedge-test.customer.store'))
            ->assertRedirect(route('saltedge-test.index'));

        $this->assertDatabaseHas('saltedge_test_customers', ['user_id' => $admin->id, 'customer_id' => '9001']);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::BASE.'/customers'
            && $request->method() === 'POST'
            && $request->header('App-id') === ['app-id']
            && $request->header('Secret') === ['secret']
            && str_starts_with((string) $request['data']['identifier'], 'spendless-test-'.$admin->id.'-'));
    }

    public function test_connect_redirects_to_salt_edge_with_a_fake_provider(): void
    {
        $admin = $this->admin();
        SaltEdgeTestCustomer::query()->create(['user_id' => $admin->id, 'customer_id' => '9001', 'identifier' => 'x']);
        Http::fake([self::BASE.'/connections/connect' => Http::response(['data' => [
            'connect_url' => 'https://www.saltedge.com/connect?token=abc',
            'expires_at' => '2026-12-01T17:00:00Z',
        ]])]);

        $this->actingAs($admin)
            ->post(route('saltedge-test.connect'), ['provider_code' => 'fakebank_simple_xf'], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://www.saltedge.com/connect?token=abc');

        Http::assertSent(fn (HttpRequest $request): bool => $request['data']['customer_id'] === '9001'
            && $request['data']['provider']['code'] === 'fakebank_simple_xf'
            && $request['data']['consent']['scopes'] === ['accounts', 'transactions']
            && $request['data']['attempt']['return_to'] === url('/saltedge-test/return')
            && $request['data']['return_connection_id'] === true);
    }

    public function test_the_page_shows_accounts_and_transactions_without_importing_them(): void
    {
        $admin = $this->admin();
        SaltEdgeTestCustomer::query()->create(['user_id' => $admin->id, 'customer_id' => '9001', 'identifier' => 'x']);
        Http::fake([
            self::BASE.'/connections?*' => Http::response(['data' => [
                ['id' => '111', 'provider_code' => 'fakebank_simple_xf', 'provider_name' => 'Fake Bank Simple', 'status' => 'active'],
            ], 'meta' => ['next_id' => null]]),
            self::BASE.'/accounts?*' => Http::response(['data' => [
                ['id' => '222', 'name' => 'Fake account 1', 'nature' => 'card', 'balance' => 2007.2, 'currency_code' => 'EUR'],
            ], 'meta' => ['next_id' => null]]),
            self::BASE.'/transactions?*' => Http::sequence()
                ->push(['data' => [['id' => '333', 'made_on' => '2026-11-30', 'amount' => -12.5, 'currency_code' => 'EUR', 'description' => 'Coffee']], 'meta' => ['next_id' => '334']])
                ->push(['data' => [['id' => '334', 'made_on' => '2026-11-29', 'amount' => 100, 'currency_code' => 'EUR', 'description' => 'Salary']], 'meta' => ['next_id' => null]]),
        ]);

        $this->actingAs($admin)->get(route('saltedge-test.index', ['connection' => '111']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('connections.0.provider_name', 'Fake Bank Simple')
                ->where('selected.accounts.0.name', 'Fake account 1')
                ->where('selected.accounts.0.transactions.0.description', 'Coffee')
                ->where('selected.accounts.0.transactions.1.description', 'Salary'));

        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/transactions?')
            && ($request->data()['from_id'] ?? null) === '334' && $request['account_id'] === '222');
        $this->assertSame(0, BankAccount::query()->count());
        $this->assertSame(0, BankTransaction::query()->count());
    }

    public function test_api_errors_are_shown_on_the_page(): void
    {
        $admin = $this->admin();
        SaltEdgeTestCustomer::query()->create(['user_id' => $admin->id, 'customer_id' => '9001', 'identifier' => 'x']);
        Http::fake([self::BASE.'/connections/connect' => Http::response(['error' => [
            'class' => 'ClientPending', 'message' => 'Client is pending',
        ]], 406)]);

        $this->actingAs($admin)->post(route('saltedge-test.connect'))
            ->assertRedirect(route('saltedge-test.index'))
            ->assertSessionHas('error', 'Salt Edge ClientPending: Client is pending');
    }

    public function test_return_from_connect_opens_the_connection(): void
    {
        $this->actingAs($this->admin())->get(route('saltedge-test.return', ['connection_id' => '111']))
            ->assertRedirect(route('saltedge-test.index', ['connection' => '111']));
    }

    public function test_callbacks_are_logged_without_csrf_or_login(): void
    {
        $this->postJson('/callbacks/saltedge/success', [
            'data' => ['connection_id' => '111', 'customer_id' => '9001', 'stage' => 'finish'],
            'meta' => ['version' => '6', 'time' => '2026-12-01T16:00:00Z'],
        ])->assertOk()->assertJson(['status' => 'ok']);

        $this->assertDatabaseHas('saltedge_test_callbacks', [
            'type' => 'success',
            'connection_id' => '111',
            'customer_id' => '9001',
            'signature_status' => SaltEdgeTestCallback::SIGNATURE_UNCHECKED,
        ]);

        $this->postJson('/callbacks/saltedge/unknown', ['data' => []])->assertNotFound();
        $this->postJson('/callbacks/saltedge/fail', ['nothing' => true])->assertStatus(400);
    }

    public function test_callback_signatures_are_verified_when_a_public_key_is_set(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $publicKeyPath = tempnam(sys_get_temp_dir(), 'se-pub');
        file_put_contents($publicKeyPath, openssl_pkey_get_details($key)['key']);
        config(['services.saltedge.callback_public_key_path' => $publicKeyPath]);

        $body = json_encode(['data' => ['connection_id' => '111', 'customer_id' => '9001'], 'meta' => ['version' => '6']]);
        openssl_sign(rtrim((string) config('app.url'), '/').'/callbacks/saltedge/notify|'.$body, $signature, $key, OPENSSL_ALGO_SHA256);

        $this->call('POST', '/callbacks/saltedge/notify', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SIGNATURE' => base64_encode($signature),
        ], $body)->assertOk();

        $this->call('POST', '/callbacks/saltedge/notify', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SIGNATURE' => base64_encode('forged'),
        ], $body)->assertUnauthorized();

        $this->assertSame(
            [SaltEdgeTestCallback::SIGNATURE_VERIFIED],
            SaltEdgeTestCallback::query()->pluck('signature_status')->all(),
        );

        unlink($publicKeyPath);
    }

    public function test_requests_are_signed_when_a_private_key_is_set(): void
    {
        $admin = $this->admin();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $privateKeyPath = tempnam(sys_get_temp_dir(), 'se-key');
        file_put_contents($privateKeyPath, $pem);
        config(['services.saltedge.private_key_path' => $privateKeyPath]);
        Http::fake([self::BASE.'/customers' => Http::response(['data' => ['customer_id' => '9001']])]);

        $this->actingAs($admin)->post(route('saltedge-test.customer.store'));

        $publicKey = openssl_pkey_get_details($key)['key'];
        Http::assertSent(function (HttpRequest $request) use ($publicKey): bool {
            $signed = $request->header('Expires-at')[0].'|POST|'.self::BASE.'/customers|'.$request->body();

            return openssl_verify($signed, base64_decode($request->header('Signature')[0]), $publicKey, OPENSSL_ALGO_SHA256) === 1;
        });

        unlink($privateKeyPath);
    }
}
