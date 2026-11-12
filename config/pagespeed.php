<?php

return [
    'enabled' => (bool) env('PAGESPEED_ENABLED', true),
    'api_key' => env('PAGESPEED_API_KEY'),
    'endpoint' => 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed',
    'timeout' => (int) env('PAGESPEED_TIMEOUT', 90),
    'rate_limit_per_minute' => (int) env('PAGESPEED_RATE_LIMIT_PER_MINUTE', 20),
    'locale' => env('PAGESPEED_LOCALE', 'it'),
    'strategies' => ['mobile', 'desktop'],
    'categories' => ['PERFORMANCE', 'ACCESSIBILITY', 'BEST_PRACTICES', 'SEO'],
];
