<?php

namespace App\Modules\Integrations\Domain\Exceptions;

class IntegrationDisabledException extends IntegrationException
{
    public static function for(string $provider, string $detail = ''): self
    {
        return new self(trim(__('Integration [:provider] is disabled in configuration.', ['provider' => $provider]).' '.__($detail)), $provider, false, null, 'disabled');
    }
}
