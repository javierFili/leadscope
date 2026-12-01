<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Leads\Application\Services\CompanyNormalizer;

/**
 * Branding of every outgoing email (header logo, brand colour and the fixed
 * contact footer). Values come from Settings › Email; the logo is an optional
 * square icon at public/brand-logo.png embedded inline (CID) when present
 * (the previous owner's public/solutiontecicon.png is no longer used).
 */
class EmailBranding
{
    public const LOGO_RELATIVE_PATH = 'brand-logo.png';

    /** @return array{company: string, team: string, email: string, phone: string, website: string, color: string, accent: string, logo_path: ?string, logo_url: ?string} */
    public function get(): array
    {
        $logo = public_path(self::LOGO_RELATIVE_PATH);
        $hasLogo = is_file($logo);
        $website = trim((string) settings('email.footer_website', ''));

        return [
            'company' => (string) (settings('email.sender_company') ?: 'Astra Nexus'),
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

    /**
     * Sender details still to be filled in Settings › Email (owner decision 2026-11-30: no
     * defaults, ask only for what is missing). "required" blocks sending: every commercial
     * email must identify the sender and give a contact address; "recommended" only warns.
     *
     * @return array{required: list<string>, recommended: list<string>}
     */
    public function missingSenderDetails(): array
    {
        $contactEmail = trim((string) settings('email.footer_email', '')) ?: trim((string) settings('email.reply_to', '')) ?: trim((string) config('mail.from.address', ''));

        return [
            'required' => array_values(array_filter([
                trim((string) settings('email.sender_company', '')) === '' ? 'sender_company' : null,
                $contactEmail === '' ? 'footer_email' : null,
            ])),
            'recommended' => array_values(array_filter([
                trim((string) settings('email.footer_email', '')) === '' ? 'footer_email' : null,
                trim((string) settings('email.footer_phone', '')) === '' ? 'footer_phone' : null,
                trim((string) settings('email.footer_website', '')) === '' ? 'footer_website' : null,
                trim((string) (settings('email.sender_name') ?: '')) === '' ? 'sender_name' : null,
            ])),
        ];
    }

    /**
     * E.164 for tel: links. National numbers get the calling code of the default country
     * (Settings › General), the same normalization used for company phones.
     */
    public static function telHref(string $phone): string
    {
        if (trim($phone) === '') {
            return '';
        }

        return app(CompanyNormalizer::class)->normalizePhone($phone) ?? (preg_replace('/[^\d+]/', '', $phone) ?? '');
    }

    /** Website shown without scheme, linked with https. */
    public static function websiteHref(string $website): string
    {
        return preg_match('#^https?://#i', $website) ? $website : 'https://'.$website;
    }
}
