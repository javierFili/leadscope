<?php

namespace App\Modules\WebsiteAnalysis\Domain\DTOs;

final class ValidatedUrl
{
    /** @param list<string> $ips addresses verified as public (used for DNS pinning) */
    public function __construct(
        public readonly string $url,
        public readonly string $scheme,
        public readonly string $host,
        public readonly int $port,
        public readonly array $ips,
    ) {}
}
