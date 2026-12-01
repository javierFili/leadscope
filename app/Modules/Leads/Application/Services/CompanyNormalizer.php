<?php

namespace App\Modules\Leads\Application\Services;

use App\Modules\Core\Support\TextNormalizer;

/** Pure functions used for persistence and duplicate detection. */
class CompanyNormalizer
{
    private const LEGAL_SUFFIXES = ['srl', 's r l', 'srls', 's r l s', 'snc', 's n c', 'sas', 's a s', 'spa', 's p a', 'sl', 's l', 'sa', 'ltd', 'llc', 'gmbh', 'di'];

    /** Shared/social hosts that do not identify a single business. */
    private const SHARED_DOMAINS = [
        'facebook.com', 'instagram.com', 'tripadvisor.com', 'tripadvisor.it', 'google.com', 'sites.google.com',
        'business.site', 'linktr.ee', 'wix.com', 'thefork.it', 'thefork.com', 'justeat.it', 'deliveroo.it', 'tiktok.com',
    ];

    public function normalizeName(?string $name): string
    {
        $simple = ' '.TextNormalizer::simplify($name).' ';
        foreach (self::LEGAL_SUFFIXES as $suffix) {
            $simple = preg_replace('/\s'.preg_quote($suffix, '/').'\s*$/', ' ', $simple) ?? $simple;
        }

        return trim($simple);
    }

    public function normalizeWebsite(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'http://'.$url;
        }
        $parts = parse_url($url);
        if (! $parts || empty($parts['host']) || ! str_contains($parts['host'], '.')) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? 'http');
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return filter_var("$scheme://$host$path$query", FILTER_VALIDATE_URL) ? "$scheme://$host".($path === '/' ? '' : $path).$query : null;
    }

    public function extractDomain(?string $url): ?string
    {
        $normalized = $this->normalizeWebsite($url);
        if (! $normalized) {
            return null;
        }
        $host = (string) parse_url($normalized, PHP_URL_HOST);

        return preg_replace('/^www\./', '', $host) ?: null;
    }

    public function isSharedDomain(?string $domain): bool
    {
        if (! $domain) {
            return false;
        }
        foreach (self::SHARED_DOMAINS as $shared) {
            if ($domain === $shared || str_ends_with($domain, '.'.$shared)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Country calling codes: [code, national trunk prefix "0" dropped in international format,
     * maximum length of a national number as people write it (used to recognise numbers that
     * already include the country code without "+")]. Italy keeps its leading 0.
     */
    public const CALLING_CODES = [
        'BO' => ['591', true, 9], 'PE' => ['51', true, 9], 'CL' => ['56', true, 10], 'AR' => ['54', true, 11],
        'BR' => ['55', true, 12], 'PY' => ['595', true, 10], 'UY' => ['598', true, 9], 'CO' => ['57', false, 10],
        'EC' => ['593', true, 10], 'VE' => ['58', true, 11], 'MX' => ['52', false, 10], 'GT' => ['502', false, 8],
        'SV' => ['503', false, 8], 'HN' => ['504', false, 8], 'NI' => ['505', false, 8], 'CR' => ['506', false, 8],
        'PA' => ['507', false, 8], 'DO' => ['1', false, 10], 'US' => ['1', false, 10],
        'IT' => ['39', false, 11], 'ES' => ['34', false, 9], 'FR' => ['33', true, 10], 'DE' => ['49', true, 12], 'PT' => ['351', false, 9],
    ];

    /**
     * E.164 normalization. National numbers get the calling code of $country (or of the
     * default country in Settings › General); numbers already in international form
     * ("+", "00" or the calling code written without "+") are kept. Unknown country:
     * digits only (no invented prefix).
     */
    public function normalizePhone(?string $phone, ?string $country = null): ?string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return null;
        }
        $hasPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }
        if (! $hasPlus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }
        if (! $hasPlus) {
            $country = strtoupper((string) ($country ?: (function_exists('settings') ? settings('general.default_country', 'BO') : 'BO')));
            [$code, $dropTrunk, $maxNational] = self::CALLING_CODES[$country] ?? [null, false, 0];
            if ($code === null) {
                return strlen($digits) >= 6 ? $digits : null;
            }
            if (! (str_starts_with($digits, $code) && strlen($digits) > $maxNational)) {
                if ($dropTrunk && str_starts_with($digits, '0')) {
                    $digits = substr($digits, 1);
                }
                $digits = $code.$digits;
            }
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
    }

    public function normalizeAddress(?string $address): string
    {
        $simple = TextNormalizer::simplify($address);

        return trim(preg_replace(['/\bvia\b/', '/\bviale\b/', '/\bpiazza\b/', '/\bp zza\b/', '/\bitaly\b|\bitalia\b/'], ['v', 'vle', 'p', 'p', ''], $simple) ?? $simple);
    }

    /** Haversine distance in meters. */
    public function distanceMeters(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): ?float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return null;
        }
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Similarity 0-100 between two already normalized names. */
    public function nameSimilarity(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 100.0;
        }
        similar_text($a, $b, $percent);
        $tokensA = array_unique(explode(' ', $a));
        $tokensB = array_unique(explode(' ', $b));
        $jaccard = count(array_intersect($tokensA, $tokensB)) / max(1, count(array_unique(array_merge($tokensA, $tokensB)))) * 100;

        return round(max($percent, $jaccard), 1);
    }
}
