<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\SaltEdgeTestCallback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives Salt Edge callbacks and logs them for the Salt Edge test page. Nothing is
 * imported. When SALTEDGE_CALLBACK_PUBLIC_KEY_PATH is set, the Signature header must
 * verify (SHA256 over "callback_url|post_body"); otherwise callbacks are kept as unchecked.
 */
class SaltEdgeCallbackController extends Controller
{
    private const MAX_BODY_BYTES = 65536;

    public function __invoke(Request $request, string $type): JsonResponse
    {
        $body = $request->getContent();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            return response()->json(['error' => 'Payload too large'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $payload = json_decode($body, true);

        if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
            return response()->json(['error' => 'Expected a JSON body with data'], Response::HTTP_BAD_REQUEST);
        }

        $signatureStatus = $this->signatureStatus($request, $body);

        if ($signatureStatus === SaltEdgeTestCallback::SIGNATURE_INVALID) {
            return response()->json(['error' => 'Invalid signature'], Response::HTTP_UNAUTHORIZED);
        }

        $data = $payload['data'];

        SaltEdgeTestCallback::query()->create([
            'type' => $type,
            'customer_id' => isset($data['customer_id']) && is_scalar($data['customer_id']) ? (string) $data['customer_id'] : null,
            'connection_id' => isset($data['connection_id']) && is_scalar($data['connection_id']) ? (string) $data['connection_id'] : null,
            'signature_status' => $signatureStatus,
            'payload' => $payload,
        ]);

        return response()->json(['status' => 'ok']);
    }

    private function signatureStatus(Request $request, string $body): string
    {
        $path = (string) config('services.saltedge.callback_public_key_path');

        if ($path === '' || ! is_readable($path)) {
            return SaltEdgeTestCallback::SIGNATURE_UNCHECKED;
        }

        $key = openssl_pkey_get_public((string) file_get_contents($path));
        $signature = base64_decode((string) $request->header('Signature', ''), true);

        if ($key === false || $signature === false || $signature === '') {
            return SaltEdgeTestCallback::SIGNATURE_INVALID;
        }

        $callbackUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($request->path(), '/');

        return openssl_verify($callbackUrl.'|'.$body, $signature, $key, OPENSSL_ALGO_SHA256) === 1
            ? SaltEdgeTestCallback::SIGNATURE_VERIFIED
            : SaltEdgeTestCallback::SIGNATURE_INVALID;
    }
}
