<?php

namespace App\Modules\Core\Support;

/** Interface languages supported by the platform. */
final class Locales
{
    public const SUPPORTED = ['es' => 'Español', 'it' => 'Italiano', 'en' => 'English'];

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::SUPPORTED);
    }
}
