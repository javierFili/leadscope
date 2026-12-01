<?php

/*
| DeepSeek API (OpenAI-compatible Chat Completions), verified 2026-11-30 at
| https://api-docs.deepseek.com/ : POST {base_url}/chat/completions, Bearer auth,
| JSON output with response_format {"type": "json_object"} (no strict schema mode:
| the schema is validated locally, like for Claude). Models: deepseek-flash,
| deepseek-v4-pro. Prices live in provider_prices (ProviderPriceSeeder).
*/

return [
    'enabled' => (bool) env('DEEPSEEK_ENABLED', true),
    'api_key' => env('DEEPSEEK_API_KEY'),
    'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
    'timeout' => (int) env('DEEPSEEK_TIMEOUT', 150),
    'rate_limit_per_minute' => (int) env('DEEPSEEK_RATE_LIMIT_PER_MINUTE', 20),
    'available_models' => ['deepseek-flash', 'deepseek-v4-pro'],
];
