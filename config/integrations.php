<?php

/*
|--------------------------------------------------------------------------
| External integrations (shared settings)
|--------------------------------------------------------------------------
|
| Provider specific settings live in google_places.php, pagespeed.php and
| anthropic.php. Credentials are ONLY read from environment variables and are
| never persisted in the database nor returned to the frontend.
|
*/

return [
    // Keys whose values are masked in every integration log entry.
    'sensitive_keys' => [
        'key', 'api_key', 'apikey', 'x-api-key', 'x-goog-api-key', 'authorization',
        'password', 'token', 'secret', 'cookie', 'set-cookie',
    ],

    // Retries for transient failures (connection errors, 429, 5xx).
    'retry' => [
        'times' => 3,
        'base_delay_ms' => 500,
        'max_delay_ms' => 8000,
    ],

    // Maximum characters of an error body stored in integration_logs.
    'max_logged_error_length' => 1000,

    'providers' => [
        'google_places' => [
            'label' => 'Google Places API (New)',
            'module' => 'Discovery',
            // env var => config key: presence is read from config (env() returns null once `config:cache` is used).
            'env' => ['GOOGLE_PLACES_API_KEY' => 'google_places.api_key'],
        ],
        'pagespeed' => [
            'label' => 'Google PageSpeed Insights API',
            'module' => 'WebsiteAnalysis',
            'env' => ['PAGESPEED_API_KEY' => 'pagespeed.api_key'],
        ],
        'deepseek' => [
            'label' => 'DeepSeek API',
            'module' => 'AIAnalysis',
            'env' => ['DEEPSEEK_API_KEY' => 'deepseek.api_key'],
        ],
        'anthropic' => [
            'label' => 'Anthropic Claude API',
            'module' => 'AIAnalysis',
            'env' => ['ANTHROPIC_API_KEY' => 'anthropic.api_key', 'ANTHROPIC_MODEL' => 'anthropic.model'],
        ],
        'webrisk' => [
            'label' => 'Google Web Risk API (optional)',
            'module' => 'SecurityAssessment',
            'env' => ['GOOGLE_WEB_RISK_API_KEY' => 'webrisk.api_key'],
        ],
        'dns_over_https' => [
            'label' => 'DNS-over-HTTPS resolver for DNSSEC (optional)',
            'module' => 'SecurityAssessment',
            'env' => ['DNS_OVER_HTTPS_ENABLED' => 'dns_over_https.enabled'],
        ],
        'smtp' => [
            'label' => 'SMTP (Laravel Mail)',
            'module' => 'Outreach',
            'env' => ['MAIL_HOST' => 'mail.mailers.smtp.host', 'MAIL_PORT' => 'mail.mailers.smtp.port', 'MAIL_USERNAME' => 'mail.mailers.smtp.username', 'MAIL_PASSWORD' => 'mail.mailers.smtp.password', 'MAIL_FROM_ADDRESS' => 'mail.from.address'],
        ],
    ],
];
