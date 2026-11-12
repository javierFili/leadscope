<?php

return [
    'enabled' => (bool) env('ANTHROPIC_ENABLED', true),
    'api_key' => env('ANTHROPIC_API_KEY'),
    'base_url' => 'https://api.anthropic.com/v1',
    'api_version' => '2026-10-21',
    'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
    // Thinking is always on for current models and consumes output tokens,
    // so keep enough head-room for thinking + the structured JSON answer.
    'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
    // low | medium | high | xhigh | max (output_config.effort)
    'effort' => env('ANTHROPIC_EFFORT', 'medium'),
    'timeout' => (int) env('ANTHROPIC_TIMEOUT', 120),
    'rate_limit_per_minute' => (int) env('ANTHROPIC_RATE_LIMIT_PER_MINUTE', 20),
    // Server-side refusal fallback (beta). When enabled, the API re-runs a
    // refused request on a fallback model chosen by refusal category.
    'refusal_fallback' => (bool) env('ANTHROPIC_REFUSAL_FALLBACK', true),
    'refusal_fallback_beta' => 'server-side-fallback-2026-07-01',
    // Only these models accept the server-side `fallbacks` parameter (e.g. Claude Haiku 5.5 does not).
    'refusal_fallback_models' => ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'],
    // Models offered in Settings > AI (the active one is stored in settings).
    'available_models' => ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5', 'claude-fable-5-2'],
    // Estimated USD per million tokens, used only for the usage log.
    'pricing' => [
        'claude-opus-5-5' => ['input' => 4.0, 'output' => 20.0],
        'claude-sonnet-5-5' => ['input' => 2.0, 'output' => 10.0],
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50],
        'claude-fable-5-2' => ['input' => 8.0, 'output' => 40.0],
    ],
];
