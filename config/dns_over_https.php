<?php

/*
| Optional DNS-over-HTTPS resolver used ONLY for the DNSSEC check (the PHP resolver
| cannot report DNSSEC). Disabled by default: enabling it sends the analyzed domain
| names to the resolver operator. Review its privacy policy before enabling
| (e.g. https://developers.cloudflare.com/1.1.1.1/privacy/public-dns-resolver/).
*/

return [
    'enabled' => (bool) env('DNS_OVER_HTTPS_ENABLED', false),
    'endpoint' => env('DNS_OVER_HTTPS_ENDPOINT', 'https://cloudflare-dns.com/dns-query'),
    'timeout' => 8,
    'rate_limit_per_minute' => 60,
];
