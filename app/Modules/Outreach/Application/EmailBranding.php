<?php

namespace App\Modules\Outreach\Application;

/**
 * Branding of every outgoing email (header logo, brand colour and the fixed
 * contact footer). Values come from Settings › Email; the logo is an optional
 * square icon at public/solutiontecicon.png embedded inline (CID) when present.
 */
class EmailBranding
{
    public const LOGO_RELATIVE_PATH = 'solutiontecicon.png';

    /** @return array{company: string, team: string, email: string, phone: string, website: string, color: string, accent: string, logo_path: ?string, logo_url: ?string} */
    public function get(): array
    {
        $logo = public_path(self::LOGO_RELATIVE_PATH);
        $hasLogo = is_file($logo);
        $website = trim((string) settings('email.footer_website', ''));

        return [
            'company' => (string) (settings('email.sender_company') ?: 'Solutiontec'),
            'team' => trim((string) settings('email.footer_team', '')),
            'email' => trim((string) settings('email.footer_email', '')),
            'phone' => trim((string) settings('email.footer_phone', '')),
            'website' => $website,
            'color' => (string) (settings('email.brand_color') ?: '#1E3A4C'),
            'accent' => (string) (settings('email.accent_color') ?: '#8CC63F'),
            'logo_path' => $hasLogo ? $logo : null,
            'logo_url' => $hasLogo ? asset(self::LOGO_RELATIVE_PATH) : null,
        ];
    }

    /** "06 456 658 57" → "+390645665857" for tel: links (Italian numbers by default). */
    public static function telHref(string $phone): string
    {
        $digits = preg_replace('/[^\d+]/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        return str_starts_with($digits, '+') ? $digits : (str_starts_with($digits, '00') ? '+'.substr($digits, 2) : '+39'.$digits);
    }

    /** Website shown without scheme, linked with https. */
    public static function websiteHref(string $website): string
    {
        return preg_match('#^https?://#i', $website) ? $website : 'https://'.$website;
    }
}
