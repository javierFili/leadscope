<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Leads\Domain\Models\Company;

/** {{variable}} placeholders available in templates and the composer. */
class VariableRenderer
{
    public const VARIABLES = [
        'company_name' => 'Company name', 'company_city' => 'City', 'company_area' => 'Area / neighborhood',
        'company_website' => 'Website', 'website_score' => 'Website score', 'opportunity_score' => 'Opportunity score',
        'sender_name' => 'Sender name', 'sender_company' => 'Sender company', 'signature' => 'Signature (HTML)',
    ];

    public function __construct(private readonly EmailHtmlSanitizer $sanitizer) {}

    /** @return array<string, ?string> raw (unescaped) values; null = not available */
    public function values(Company $company): array
    {
        return [
            'company_name' => $company->name,
            'company_city' => $company->city,
            'company_area' => $company->area,
            'company_website' => $company->website,
            'website_score' => $company->website_score !== null ? (string) $company->website_score : null,
            'opportunity_score' => $company->opportunity_score !== null ? (string) $company->opportunity_score : null,
            'sender_name' => settings('email.sender_name') ?: null,
            'sender_company' => settings('email.sender_company') ?: null,
            // Without a custom HTML signature: sender name + company.
            'signature' => settings('email.signature_html') ?: (settings('email.sender_name')
                ? implode('<br>', array_map('e', array_filter([settings('email.sender_name'), settings('email.sender_company')])))
                : null),
        ];
    }

    /**
     * Replace placeholders; values are escaped except the (already sanitized) signature.
     *
     * @return array{html: string, missing: list<string>, unknown: list<string>}
     */
    public function render(string $html, Company $company): array
    {
        $values = $this->values($company);
        $missing = [];
        $unknown = [];
        $out = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($values, &$missing, &$unknown) {
            $key = $m[1];
            if (! array_key_exists($key, $values)) {
                $unknown[] = $key;

                return $m[0];
            }
            if ($values[$key] === null || $values[$key] === '') {
                $missing[] = $key;

                return $m[0];
            }

            return $key === 'signature' ? $this->sanitizer->clean($values[$key]) : e($values[$key]);
        }, $html) ?? $html;

        return ['html' => $out, 'missing' => array_values(array_unique($missing)), 'unknown' => array_values(array_unique($unknown))];
    }

    public function renderText(string $text, Company $company): string
    {
        return html_entity_decode(strip_tags($this->render(e($text), $company)['html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
