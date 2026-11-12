<?php

namespace App\Modules\Integrations\Domain\Exceptions;

class RateLimitedException extends IntegrationException
{
    public function __construct(string $provider, public readonly int $retryAfterSeconds = 60, ?int $statusCode = null)
    {
        parent::__construct(__('Integration [:provider] is rate limited. Retry in :seconds s.', ['provider' => $provider, 'seconds' => $retryAfterSeconds]), $provider, true, $statusCode, 'rate_limited');
    }
}
