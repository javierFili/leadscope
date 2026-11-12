<?php

namespace App\Modules\Integrations\Application;

/** Removes credentials from anything that may end up in logs. */
class SensitiveDataMasker
{
    /** Keep scheme, host and path only: query strings may carry API keys. */
    public function endpoint(string $url): string
    {
        $parts = parse_url($url);
        if (! $parts || empty($parts['host'])) {
            return mb_substr(preg_replace('/\?.*$/', '', $url) ?? '', 0, 500);
        }

        return mb_substr(($parts['scheme'] ?? 'https').'://'.$parts['host'].($parts['path'] ?? ''), 0, 500);
    }

    public function text(?string $text, int $max = 1000): ?string
    {
        if ($text === null) {
            return null;
        }
        $keys = implode('|', array_map(fn ($k) => preg_quote($k, '/'), config('integrations.sensitive_keys', [])));
        $text = preg_replace('/("?(?:'.$keys.')"?\s*[:=]\s*"?)[^"&\s,}]+/i', '$1[redacted]', $text) ?? $text;
        $text = preg_replace('/\b(sk-ant-[A-Za-z0-9_-]{6})[A-Za-z0-9_-]+/', '$1…[redacted]', $text) ?? $text;
        $text = preg_replace('/\bAIza[0-9A-Za-z_-]{10,}/', 'AIza…[redacted]', $text) ?? $text;
        foreach (['google_places.api_key', 'pagespeed.api_key', 'anthropic.api_key', 'mail.mailers.smtp.password'] as $secretKey) {
            $secret = (string) config($secretKey);
            if (strlen($secret) >= 6) {
                $text = str_replace($secret, '[redacted]', $text);
            }
        }

        return mb_substr($text, 0, $max);
    }
}
