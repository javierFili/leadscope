<?php

namespace App\Modules\Integrations\Infrastructure\Anthropic;

use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;

/** Translates Anthropic API failures into actionable, secret-free messages. */
class ClaudeExceptionHandler
{
    public function handle(IntegrationException $e): IntegrationException
    {
        if ($e instanceof RateLimitedException) {
            return $e; // keep the type: jobs release it with the provider's Retry-After
        }

        $message = match (true) {
            $e->statusCode === 400 && str_contains(strtolower($e->getMessage()), 'credit balance') => 'The Anthropic account has no credit left. Add credit in the Anthropic Console (Plans & Billing) and retry the analysis.',
            default => null,
        } ?? match ($e->statusCode) {
            400 => 'Anthropic rejected the request (HTTP 400). Check ANTHROPIC_MODEL and the analysis schema. '.$e->getMessage(),
            401 => 'Anthropic authentication failed: ANTHROPIC_API_KEY is invalid.',
            403 => 'The Anthropic API key has no permission for this model or feature.',
            404 => 'The configured Claude model was not found. Check ANTHROPIC_MODEL.',
            413 => 'The analysis input is too large for a single request.',
            429 => 'Anthropic rate limit reached. The job will retry later.',
            500, 502, 503, 529 => 'Anthropic is temporarily unavailable. The job will retry later.',
            default => $e->getMessage(),
        };

        return new IntegrationException($message, ClaudeClient::PROVIDER, $e->retryable, $e->statusCode, $e->errorType, $e);
    }
}
