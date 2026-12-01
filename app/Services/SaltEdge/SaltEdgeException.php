<?php

namespace App\Services\SaltEdge;

use RuntimeException;
use Throwable;

/**
 * A Salt Edge API error, with its error class (https://docs.saltedge.com/v6/#errors-ais).
 */
class SaltEdgeException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $errorClass = null,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    public static function fromResponse(?array $body, int $status): self
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : (is_array($body) ? $body : []);
        $class = $error['class'] ?? $error['error_class'] ?? null;
        $message = $error['message'] ?? $error['error_message'] ?? 'request failed';

        return new self(
            sprintf('Salt Edge %s: %s', is_string($class) ? $class : 'HTTP '.$status, is_string($message) ? $message : 'request failed'),
            is_string($class) ? $class : null,
            $status,
        );
    }
}
