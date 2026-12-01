<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\SaltEdgeTestCallback;
use App\Models\SaltEdgeTestCustomer;
use App\Services\SaltEdge\SaltEdgeClient;
use App\Services\SaltEdge\SaltEdgeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin-only page for trying Salt Edge with its fake providers while the client is in
 * Pending status. It reads accounts and transactions straight from Salt Edge and shows
 * them; nothing is imported into wallets.
 */
class SaltEdgeTestController extends Controller
{
    /** Fake providers (country XF), the only ones a Pending client may connect. */
    public const FAKE_PROVIDERS = [
        'fakebank_simple_xf',
        'fakebank_oauth_xf',
        'fakebank_select_xf',
        'fakebank_interactive_xf',
        'fakebank_oauth_with_pending_xf',
        'fakebank_with_possible_duplicates_xf',
        'fake_demobank_xf',
        'fake_with_error_client_xf',
    ];

    public const CALLBACK_TYPES = ['success', 'fail', 'notify', 'destroy', 'service', 'provider-changes'];

    public function index(Request $request, SaltEdgeClient $client): InertiaResponse
    {
        $customer = SaltEdgeTestCustomer::query()->where('user_id', $request->user()->id)->first();
        $error = null;
        $connections = [];
        $selected = null;

        if ($client->isConfigured() && $customer !== null) {
            try {
                $connections = array_map($this->connectionRow(...), $client->connections($customer->customer_id));

                $selectedId = (string) $request->query('connection', '');
                $known = array_column($connections, 'id');

                if ($selectedId !== '' && in_array($selectedId, $known, true)) {
                    $selected = $this->connectionDetails($client, $customer->customer_id, $selectedId);
                }
            } catch (SaltEdgeException $exception) {
                $error = $exception->getMessage();
            }
        }

        return Inertia::render('banking/saltedge-test', [
            'configured' => $client->isConfigured(),
            'signing' => filled(config('services.saltedge.private_key_path')),
            'verifiesCallbacks' => filled(config('services.saltedge.callback_public_key_path')),
            'customer' => $customer?->only(['customer_id', 'identifier', 'created_at']),
            'connections' => $connections,
            'selected' => $selected,
            'error' => $error,
            'fakeProviders' => self::FAKE_PROVIDERS,
            'returnUrl' => route('saltedge-test.return'),
            'callbackUrls' => collect(self::CALLBACK_TYPES)
                ->map(fn (string $type): array => ['type' => $type, 'url' => route('saltedge.callback', $type)])
                ->all(),
            'callbacks' => SaltEdgeTestCallback::query()
                ->when(
                    $customer !== null,
                    fn ($query) => $query->where(fn ($inner) => $inner
                        ->where('customer_id', $customer->customer_id)
                        ->orWhereNull('customer_id')),
                    fn ($query) => $query->whereNull('customer_id'),
                )
                ->latest('id')
                ->limit(25)
                ->get()
                ->map(fn (SaltEdgeTestCallback $callback): array => [
                    'id' => $callback->id,
                    'type' => $callback->type,
                    'connection_id' => $callback->connection_id,
                    'signature_status' => $callback->signature_status,
                    'payload' => $callback->payload,
                    'received_at' => $callback->created_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    public function storeCustomer(Request $request, SaltEdgeClient $client): RedirectResponse
    {
        abort_unless($client->isConfigured(), Response::HTTP_NOT_FOUND);

        if (SaltEdgeTestCustomer::query()->where('user_id', $request->user()->id)->exists()) {
            return to_route('saltedge-test.index');
        }

        $identifier = sprintf('spendless-test-%d-%s', $request->user()->id, Str::lower(Str::random(8)));

        try {
            $response = $client->createCustomer($identifier);
        } catch (SaltEdgeException $exception) {
            return to_route('saltedge-test.index')->with('error', $exception->getMessage());
        }

        $customerId = (string) (Arr::get($response, 'data.customer_id') ?? Arr::get($response, 'data.id', ''));

        if ($customerId === '') {
            return to_route('saltedge-test.index')->with('error', 'Salt Edge did not return a customer id.');
        }

        SaltEdgeTestCustomer::query()->create([
            'user_id' => $request->user()->id,
            'customer_id' => $customerId,
            'identifier' => $identifier,
        ]);

        return to_route('saltedge-test.index')->with('success', 'Salt Edge customer created.');
    }

    public function destroyCustomer(Request $request, SaltEdgeClient $client): RedirectResponse
    {
        $customer = SaltEdgeTestCustomer::query()->where('user_id', $request->user()->id)->firstOrFail();

        try {
            $client->removeCustomer($customer->customer_id);
        } catch (SaltEdgeException $exception) {
            if ($exception->errorClass !== 'CustomerNotFound') {
                return to_route('saltedge-test.index')->with('error', $exception->getMessage());
            }
        }

        $customer->delete();

        return to_route('saltedge-test.index')->with('success', 'Salt Edge customer and its connections removed.');
    }

    public function connect(Request $request, SaltEdgeClient $client): Response
    {
        $validated = $request->validate([
            'provider_code' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
        ]);

        $customer = SaltEdgeTestCustomer::query()->where('user_id', $request->user()->id)->firstOrFail();

        try {
            $connect = $client->connect(
                $customer->customer_id,
                route('saltedge-test.return'),
                $validated['provider_code'] ?? null,
                (int) config('services.saltedge.history_days', 90),
            );
        } catch (SaltEdgeException $exception) {
            return to_route('saltedge-test.index')->with('error', $exception->getMessage());
        }

        if ($connect['connect_url'] === '') {
            return to_route('saltedge-test.index')->with('error', 'Salt Edge did not return a Connect URL.');
        }

        return Inertia::location($connect['connect_url']);
    }

    /**
     * Salt Edge Connect sends the user back here (attempt.return_to), with connection_id
     * and, on failure, error_class in the query string.
     */
    public function return(Request $request): RedirectResponse
    {
        $connectionId = (string) $request->query('connection_id', '');
        $errorClass = (string) $request->query('error_class', '');
        $parameters = $connectionId !== '' && preg_match('/^\d+$/', $connectionId) === 1 ? ['connection' => $connectionId] : [];

        $redirect = to_route('saltedge-test.index', $parameters);

        if ($errorClass !== '') {
            return $redirect->with('error', 'Salt Edge Connect ended with '.Str::limit($errorClass, 80).'.');
        }

        return $redirect->with('success', $connectionId !== ''
            ? 'Back from Salt Edge. The connection may still be fetching; reload in a few seconds if accounts are missing.'
            : 'Back from Salt Edge without a connection.');
    }

    public function destroyConnection(Request $request, SaltEdgeClient $client, string $connection): RedirectResponse
    {
        $customer = SaltEdgeTestCustomer::query()->where('user_id', $request->user()->id)->firstOrFail();

        try {
            $owned = collect($client->connections($customer->customer_id))
                ->contains(fn (array $row): bool => (string) ($row['id'] ?? '') === $connection);

            abort_unless($owned, Response::HTTP_NOT_FOUND);

            $client->removeConnection($connection);
        } catch (SaltEdgeException $exception) {
            return to_route('saltedge-test.index')->with('error', $exception->getMessage());
        }

        return to_route('saltedge-test.index')->with('success', 'Connection removed.');
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<string, mixed>
     */
    private function connectionRow(array $connection): array
    {
        return [
            'id' => (string) ($connection['id'] ?? ''),
            'provider_code' => $connection['provider_code'] ?? null,
            'provider_name' => $connection['provider_name'] ?? null,
            'country_code' => $connection['country_code'] ?? null,
            'status' => $connection['status'] ?? null,
            'last_stage' => Arr::get($connection, 'last_attempt.last_stage.name'),
            'created_at' => $connection['created_at'] ?? null,
            'raw' => $connection,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionDetails(SaltEdgeClient $client, string $customerId, string $connectionId): array
    {
        $accounts = $client->accounts($customerId, $connectionId);

        return [
            'id' => $connectionId,
            'accounts' => array_map(fn (array $account): array => [
                'id' => (string) ($account['id'] ?? ''),
                'name' => $account['name'] ?? null,
                'nature' => $account['nature'] ?? null,
                'balance' => $account['balance'] ?? null,
                'currency_code' => $account['currency_code'] ?? null,
                'iban' => Arr::get($account, 'extra.iban'),
                'transactions' => array_map(fn (array $transaction): array => [
                    'id' => (string) ($transaction['id'] ?? ''),
                    'made_on' => $transaction['made_on'] ?? null,
                    'amount' => $transaction['amount'] ?? null,
                    'currency_code' => $transaction['currency_code'] ?? null,
                    'description' => $transaction['description'] ?? null,
                    'category' => $transaction['category'] ?? null,
                    'status' => $transaction['status'] ?? null,
                    'raw' => $transaction,
                ], $client->transactions($connectionId, (string) ($account['id'] ?? ''))),
                'raw' => $account,
            ], $accounts),
        ];
    }
}
