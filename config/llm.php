<?php

/*
| LLM provider selection and analysis tiers (LeadScope 2.0).
|
| Settings › AI › provider chooses the provider; each AI analysis runs at a tier:
|   basic    — cheap classification/extraction, may run automatically
|   standard — commercial analysis of a selected account (default for manual work)
|   deep     — in-depth research, only on explicit request
| A tier maps to model + reasoning for each provider. Max tokens bound the cost
| of a single call (thinking tokens count as output).
*/

return [
    'default_provider' => env('LLM_PROVIDER', 'deepseek'),
    'providers' => ['deepseek' => 'DeepSeek', 'anthropic' => 'Anthropic Claude'],
    'default_tier' => 'standard',

    'tiers' => [
        'deepseek' => [
            'basic' => ['model' => 'deepseek-flash', 'thinking' => false, 'effort' => null, 'max_tokens' => 4000],
            'standard' => ['model' => 'deepseek-v4-pro', 'thinking' => false, 'effort' => null, 'max_tokens' => 8000],
            'deep' => ['model' => 'deepseek-v4-pro', 'thinking' => true, 'effort' => 'high', 'max_tokens' => 32000],
        ],
        'anthropic' => [
            'basic' => ['model' => 'claude-haiku-5-5', 'thinking' => true, 'effort' => 'low', 'max_tokens' => 8000],
            // null model = Settings › AI › model (backwards compatible with the existing single-model setting)
            'standard' => ['model' => null, 'thinking' => true, 'effort' => 'medium', 'max_tokens' => 16000],
            'deep' => ['model' => 'claude-opus-5-5', 'thinking' => true, 'effort' => 'high', 'max_tokens' => 32000],
        ],
    ],
];
