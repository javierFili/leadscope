<?php

namespace App\Modules\WebsiteAnalysis\Domain\Exceptions;

use App\Modules\Core\Domain\Exceptions\BusinessRuleException;

/** The URL points to a forbidden destination (private network, bad scheme/port...). */
class UnsafeUrlException extends BusinessRuleException
{
    /** Reasons that describe an unreachable site rather than a forbidden destination. */
    public const NETWORK_REASONS = ['the website could not be reached (:reason)', 'redirect without location', 'too many redirects'];

    /** @param array<string, scalar> $params */
    public function __construct(public readonly string $reason, array $params = [])
    {
        parent::__construct('URL rejected: :reason', 'unsafe_url', [], ['reason' => __($reason, $params)]);
    }

    /** True when the destination itself is forbidden (SSRF guard), not just unreachable. */
    public function isBlockedDestination(): bool
    {
        return ! in_array($this->reason, self::NETWORK_REASONS, true);
    }
}
