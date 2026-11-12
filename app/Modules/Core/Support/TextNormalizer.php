<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Str;

final class TextNormalizer
{
    /** Lowercase ASCII, single spaces, punctuation removed. */
    public static function simplify(?string $value): string
    {
        $value = Str::lower(Str::ascii((string) $value));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = Str::lower(trim((string) $email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
