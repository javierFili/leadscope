<?php

namespace App\Modules\Assessments\Application\Support;

/**
 * Keeps evidence/observations small: strings are cut, lists are capped and
 * nesting is limited. Full HTML or HTTP responses are never stored.
 */
final class EvidenceLimiter
{
    public static function limit(array $data, int $maxBytes, int $maxString = 300, int $maxItems = 25, int $depth = 4): array
    {
        $limited = self::walk($data, $maxString, $maxItems, $depth);
        $json = json_encode($limited, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json !== false && strlen($json) <= $maxBytes) {
            return $limited;
        }

        return self::walk($data, 120, 8, 2) + ['_truncated' => true];
    }

    private static function walk(mixed $value, int $maxString, int $maxItems, int $depth): mixed
    {
        if (is_string($value)) {
            return mb_strlen($value) > $maxString ? mb_substr($value, 0, $maxString).'…' : $value;
        }
        if (! is_array($value)) {
            return is_float($value) ? round($value, 4) : $value;
        }
        if ($depth <= 0) {
            return '[…]';
        }
        $out = [];
        $i = 0;
        foreach ($value as $k => $v) {
            if ($i++ >= $maxItems) {
                $out['_more'] = count($value) - $maxItems;
                break;
            }
            $out[$k] = self::walk($v, $maxString, $maxItems, $depth - 1);
        }

        return $out;
    }
}
