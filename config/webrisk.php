<?php

/*
| Google Web Risk API (commercial use allowed under its Terms of Service, unlike
| the Safe Browsing Lookup API which is non-commercial). Optional: without a key
| the reputation analyzer reports "not_configured". The key lives only in .env.
| Pricing/limits: https://cloud.google.com/web-risk/pricing (review before enabling).
*/

return [
    'enabled' => (bool) env('GOOGLE_WEB_RISK_ENABLED', true),
    'api_key' => env('GOOGLE_WEB_RISK_API_KEY'),
    'endpoint' => 'https://webrisk.googleapis.com/v1/uris:search',
    'threat_types' => ['MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE'],
    'timeout' => 10,
    'rate_limit_per_minute' => 30,
];
