<?php

namespace App\Modules\Integrations\Domain\Exceptions;

class UsageLimitExceededException extends IntegrationException
{
    public static function for(string $provider, string $detail = ''): self
    {
        return new self(trim(__('Integration [:provider] monthly usage limit reached.', ['provider' => $provider]).' '.__($detail)), $provider, false, null, 'usage_limit');
    }
}
