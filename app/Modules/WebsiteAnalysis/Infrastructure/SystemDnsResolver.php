<?php

namespace App\Modules\WebsiteAnalysis\Infrastructure;

use App\Modules\WebsiteAnalysis\Domain\Contracts\DnsResolver;

class SystemDnsResolver implements DnsResolver
{
    public function resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($aaaa as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
