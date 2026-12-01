<?php

namespace App\Services\SaltEdge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The Salt Edge Account Information API v6 calls the Salt Edge test page uses.
 *
 * Requests carry the App-id and Secret headers. When SALTEDGE_PRIVATE_KEY_PATH is set they
 * are also signed (Expires-at and Signature headers), which Salt Edge requires once the
 * client is Live and accepts before that.
 */
class SaltEdgeClient
{
    /** Pages followed for one list call; plenty for fake providers. */
    private const MAX_PAGES = 10;

    public function isConfigured(): bool
    {
        return filled(config('services.saltedge.app_id')) && filled(config('services.saltedge.secret'));
    }

    /**
     * @return array<string, mixed>
     */
    public function createCustomer(string $identifier): array
    {
        return $this->request('POST', '/customers', ['data' => ['identifier' => $identifier]]);
    }

    public function removeCustomer(string $customerId): void
    {
        $this->request('DELETE', '/customers/'.rawurlencode($customerId));
    }

    /**
     * Starts Salt Edge Connect for a new connection.
     *
     * @return array{connect_url: string, expires_at: string|null}
     */
    public function connect(string $customerId, string $returnTo, ?string $providerCode = null, int $historyDays = 90): array
    {
        $fromDate = now()->subDays(max(1, $historyDays))->toDateString();

        $data = [
            'customer_id' => $customerId,
            'consent' => [
                'scopes' => ['accounts', 'transactions'],
                'from_date' => $fromDate,
            ],
            'attempt' => [
                'fetch_scopes' => ['accounts', 'balance', 'transactions'],
                'fetch_from_date' => $fromDate,
                'return_to' => $returnTo,
            ],
            'return_connection_id' => true,
            'return_error_class' => true,
        ];

        if ($providerCode !== null && $providerCode !== '') {
            $data['provider'] = ['code' => $providerCode, 'include_sandboxes' => true];
            $data['widget'] = ['skip_provider_selection' => true];
        } else {
            $data['provider'] = ['include_sandboxes' => true];
        }

        $response = $this->request('POST', '/connections/connect', ['data' => $data]);

        return [
            'connect_url' => (string) ($response['data']['connect_url'] ?? ''),
            'expires_at' => isset($response['data']['expires_at']) ? (string) $response['data']['expires_at'] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function connections(string $customerId): array
    {
        return $this->list('/connections', ['customer_id' => $customerId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function connection(string $connectionId): array
    {
        $response = $this->request('GET', '/connections/'.rawurlencode($connectionId));

        return is_array($response['data'] ?? null) ? $response['data'] : [];
    }

    public function removeConnection(string $connectionId): void
    {
        $this->request('DELETE', '/connections/'.rawurlencode($connectionId));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function accounts(string $customerId, string $connectionId): array
    {
        return $this->list('/accounts', ['customer_id' => $customerId, 'connection_id' => $connectionId]);
    }

    /**
     * Posted (non-pending) transactions of one account.
     *
     * @return list<array<string, mixed>>
     */
    public function transactions(string $connectionId, string $accountId): array
    {
        return $this->list('/transactions', ['connection_id' => $connectionId, 'account_id' => $accountId]);
    }

    /**
     * Follows meta.next_id until the last page.
     *
     * @param  array<string, string>  $query
     * @return list<array<string, mixed>>
     */
    private function list(string $path, array $query): array
    {
        $items = [];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = $this->request('GET', $path.'?'.http_build_query($query));

            foreach ((array) ($response['data'] ?? []) as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }

            $nextId = $response['meta']['next_id'] ?? null;

            if ($nextId === null || $nextId === '') {
                break;
            }

            $query['from_id'] = (string) $nextId;
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = rtrim((string) config('services.saltedge.base_url'), '/').$path;
        $payload = $body === null ? '' : (string) json_encode($body, JSON_UNESCAPED_SLASHES);

        try {
            $request = Http::acceptJson()
                ->withHeaders([
                    'App-id' => (string) config('services.saltedge.app_id'),
                    'Secret' => (string) config('services.saltedge.secret'),
                    ...$this->signatureHeaders($method, $url, $payload),
                ])
                ->timeout(30);

            if ($body !== null) {
                $request = $request->withBody($payload, 'application/json');
            }

            $response = $request->send($method, $url);
        } catch (ConnectionException $exception) {
            throw new SaltEdgeException('Could not reach Salt Edge: '.$exception->getMessage(), previous: $exception);
        }

        $json = $response->json();

        if ($response->failed()) {
            throw SaltEdgeException::fromResponse(is_array($json) ? $json : null, $response->status());
        }

        return is_array($json) ? $json : [];
    }

    /**
     * Expires-at|METHOD|full URL|body, signed with SHA256 and the client's RSA private key.
     *
     * @return array<string, string>
     */
    private function signatureHeaders(string $method, string $url, string $payload): array
    {
        $path = (string) config('services.saltedge.private_key_path');

        if ($path === '' || ! is_readable($path)) {
            return [];
        }

        $key = openssl_pkey_get_private((string) file_get_contents($path));

        if ($key === false) {
            throw new SaltEdgeException('SALTEDGE_PRIVATE_KEY_PATH does not hold a readable RSA private key.');
        }

        $expiresAt = (string) (now()->timestamp + 60);
        openssl_sign($expiresAt.'|'.strtoupper($method).'|'.$url.'|'.$payload, $signature, $key, OPENSSL_ALGO_SHA256);

        return [
            'Expires-at' => $expiresAt,
            'Signature' => base64_encode($signature),
        ];
    }
}
