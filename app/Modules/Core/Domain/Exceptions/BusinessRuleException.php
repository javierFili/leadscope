<?php

namespace App\Modules\Core\Domain\Exceptions;

use DomainException;

/**
 * A request is valid but violates a business rule (invalid state transition,
 * blocked by compliance, provider not configured...). Rendered as HTTP 422.
 */
class BusinessRuleException extends DomainException
{
    /**
     * The message is an English template (translation key) with :placeholders,
     * translated to the current request locale (lang/{es,it}.json).
     *
     * @param  array<string, mixed>  $context
     * @param  array<string, scalar|null>  $params
     */
    public function __construct(string $message, public readonly string $errorCode = 'business_rule', public readonly array $context = [], array $params = [])
    {
        parent::__construct(__($message, $params));
    }
}
