<?php

namespace App\Modules\Integrations\Domain\Exceptions;

/** The provider answered but the content is unusable (invalid JSON, schema mismatch, refusal...). */
class ProviderResponseException extends IntegrationException
{
    public static function invalid(string $provider, string $reason, bool $retryable = false): self
    {
        return new self("Invalid response from [$provider]: $reason", $provider, $retryable, null, 'invalid_response');
    }
}
