<?php

namespace App\Modules\Integrations\Domain\Exceptions;

class IntegrationNotConfiguredException extends IntegrationException
{
    public static function for(string $provider, string $detail = ''): self
    {
        return new self(trim(__('Integration [:provider] is not configured. Set the required environment variables.', ['provider' => $provider]).' '.__($detail)), $provider, false, null, 'not_configured');
    }
}
