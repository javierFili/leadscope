<?php

namespace App\Modules\Compliance\Application;

use App\Modules\Leads\Application\Services\CompanyNormalizer;
use App\Modules\Leads\Application\Services\PeopleService;

/** Normalized keys used to suppress and to look up non-email channels. */
final class SuppressionKeys
{
    public static function phone(string $phone, ?string $country = null): ?string
    {
        return app(CompanyNormalizer::class)->normalizePhone($phone, $country);
    }

    public static function profile(string $url): string
    {
        return PeopleService::hashUrl($url);
    }
}
