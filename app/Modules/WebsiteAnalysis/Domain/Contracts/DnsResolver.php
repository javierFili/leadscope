<?php

namespace App\Modules\WebsiteAnalysis\Domain\Contracts;

interface DnsResolver
{
    /** @return list<string> IPv4/IPv6 addresses for the host (empty when it does not resolve) */
    public function resolve(string $host): array;
}
