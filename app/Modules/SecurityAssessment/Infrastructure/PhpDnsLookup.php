<?php

namespace App\Modules\SecurityAssessment\Infrastructure;

use App\Modules\SecurityAssessment\Domain\Contracts\DnsLookup;
use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;

/** System resolver through dns_get_record(). Never shells out to dig/nslookup. */
class PhpDnsLookup implements DnsLookup
{
    private const TYPES = ['A' => DNS_A, 'AAAA' => DNS_AAAA, 'MX' => DNS_MX, 'TXT' => DNS_TXT, 'CAA' => DNS_CAA, 'NS' => DNS_NS];

    public function query(string $name, string $type): DnsAnswer
    {
        $type = strtoupper($type);
        if (! isset(self::TYPES[$type]) || ! preg_match('/^[a-z0-9._-]{1,253}$/i', $name)) {
            return DnsAnswer::error('invalid query');
        }
        $result = @dns_get_record($name, self::TYPES[$type]);
        if ($result === false) {
            return DnsAnswer::error('DNS query failed');
        }
        $records = [];
        foreach ($result as $r) {
            if (($r['type'] ?? null) !== $type) {
                continue; // CNAME chain entries
            }
            $records[] = match ($type) {
                'A' => ['ip' => $r['ip'] ?? null],
                'AAAA' => ['ipv6' => $r['ipv6'] ?? null],
                'MX' => ['target' => $r['target'] ?? null, 'pri' => $r['pri'] ?? null],
                'TXT' => ['txt' => isset($r['entries']) ? implode('', (array) $r['entries']) : ($r['txt'] ?? '')],
                'CAA' => ['flags' => $r['flags'] ?? 0, 'tag' => $r['tag'] ?? null, 'value' => $r['value'] ?? null],
                'NS' => ['target' => $r['target'] ?? null],
            };
        }

        return DnsAnswer::found($records);
    }
}
