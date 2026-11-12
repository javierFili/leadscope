<?php

namespace App\Modules\Integrations\Domain\Exceptions;

use RuntimeException;
use Throwable;

/** Base class for every provider failure. `retryable` drives job retry decisions. */
class IntegrationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $provider,
        public readonly bool $retryable = false,
        public readonly ?int $statusCode = null,
        public readonly string $errorType = 'integration_error',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
