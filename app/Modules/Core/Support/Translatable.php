<?php

namespace App\Modules\Core\Support;

/**
 * Text that is STORED in English (as a translation key with :placeholders) and
 * translated when it is READ, so every user sees it in their own language.
 *
 *   Translatable::make('Website score :score/100', ['score' => 48])   // ['t' => …, 'p' => […]]
 *   Translatable::render($stored, 'it')                                // "Punteggio sito web 48/100"
 */
final class Translatable
{
    /** @param array<string, scalar|null> $params */
    public static function make(string $template, array $params = []): array
    {
        return ['t' => $template, 'p' => $params];
    }

    /** Accepts a plain string, a {t,p} array, or a list of them (returns a list). */
    public static function render(mixed $value, ?string $locale = null, array $params = []): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (is_array($value) && array_key_exists('t', $value)) {
            return __((string) $value['t'], self::params($value['p'] ?? [], $locale), $locale);
        }
        if (is_array($value)) {
            return array_map(fn ($v) => self::render($v, $locale), $value);
        }

        return __((string) $value, self::params($params, $locale), $locale);
    }

    /** Parameters may themselves be translatable keys (e.g. a status label). */
    private static function params(array $params, ?string $locale): array
    {
        return array_map(fn ($p) => is_array($p) && array_key_exists('t', $p) ? self::render($p, $locale) : $p, $params);
    }
}
