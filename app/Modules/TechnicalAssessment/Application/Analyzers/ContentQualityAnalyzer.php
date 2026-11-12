<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\TechnicalAssessment\Application\Support\SiteSignals;

/** Content & presentation quality observable on the homepage. Nothing is inferred beyond the HTML. */
class ContentQualityAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'content';

    protected const CATEGORY = 'content';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $html = $context->homepageHtml();
        if (! $html) {
            return AnalyzerResult::notAvailable(__('The homepage HTML is not available: :error', ['error' => $context->homepageHtmlError()]));
        }
        $s = $context->remember('site_signals', fn () => SiteSignals::extract($html));
        $url = $html->url;
        $category = $context->company['category'];
        $relevant = fn (string $key) => $category === null || in_array($category, (array) config("technical_assessment.relevance.{$key}", []), true);
        $f = [];

        $phone = $s['tel_links'] > 0 || $s['phones_in_text'];
        $email = $s['mailto_links'] > 0;
        $f[] = (! $phone && ! $email && ! $s['contact_form'] && ! $s['contact_page_link'])
            ? $this->issue('content_no_contact_info', Severity::High, 'No contact information on the homepage', 'No phone number, e-mail, contact form or contact page link was found on the homepage.', 'Show phone, e-mail and a contact link in the header and footer.', ['phone' => false, 'email' => false], 1.0, $url)
            : $this->ok('content_no_contact_info', 'Contact information visible', ['phone' => $phone, 'email' => $email, 'contact_form' => $s['contact_form']]);

        if ($relevant('local')) {
            $f[] = $s['address_visible']
                ? $this->ok('content_no_address', 'Address visible')
                : $this->issue('content_no_address', Severity::Medium, 'Address not visible', 'No street address was found on the homepage text or structured data.', 'Show the full address with a map link on the homepage.', [], 0.8, $url);
        }

        $f[] = $s['word_count'] < 150
            ? $this->issue('content_thin', Severity::Medium, 'Very little text content', 'The homepage contains about :count words, too little to describe the business and its services.', 'Add a clear description of the business, its services and what makes it different.', ['words' => $s['word_count'], 'headings' => $s['headings']], 0.9, $url, null, ['count' => $s['word_count']])
            : $this->ok('content_thin', 'Enough text content', ['words' => $s['word_count']]);

        $f[] = (! $s['description'] && ! $s['services_mentioned'])
            ? $this->issue('content_no_description', Severity::Low, 'Business offer not described', 'Neither a meta description nor a description of services/offer was found.', 'Describe the business, its services and its area in the first screen.', [], 0.7, $url)
            : $this->ok('content_no_description', 'Business offer described', ['meta_description' => $s['description'], 'services_mentioned' => $s['services_mentioned']], 0.7);

        if ($relevant('prices')) {
            $f[] = $s['prices'] > 0 || $s['menu_link']
                ? $this->ok('content_no_prices', 'Prices or menu available', ['prices_found' => $s['prices'], 'menu_link' => $s['menu_link']], 0.8)
                : $this->issue('content_no_prices', Severity::Low, 'No price information', 'No prices or menu link were found on the homepage.', 'Publish prices or an online menu so visitors can decide quickly.', [], 0.7, $url);
        }

        if ($relevant('multilingual')) {
            $f[] = $s['languages']
                ? $this->ok('content_single_language', 'Several languages available', ['languages' => $s['languages']], 0.8)
                : $this->issue('content_single_language', Severity::Low, 'Site available in one language only', 'No alternate language versions (hreflang or language links) were found; foreign visitors cannot read the site.', 'Offer at least an English version of the key pages.', [], 0.7, $url);
        }

        if ($context->company['phone'] && $s['phones_in_text']) {
            $own = substr(preg_replace('/\D+/', '', (string) $context->company['phone']), -9);
            $match = collect($s['phones_in_text'])->contains(fn ($p) => str_ends_with($p, $own) || str_ends_with($own, substr($p, -9)));
            $f[] = $match
                ? $this->ok('content_phone_mismatch', 'Phone on the site matches the company file', [], 0.6)
                : $this->issue('content_phone_mismatch', Severity::Low, 'Phone on the site differs from the directory', 'The phone numbers shown on the site do not match the number in the company file (directory/provider data).', 'Make the phone number consistent across the website and online listings.', ['site_phones' => array_slice($s['phones_in_text'], 0, 3)], 0.6, $url);
        }

        $f[] = $s['images'] === 0
            ? $this->issue('content_no_images', Severity::Low, 'No images on the homepage', 'The homepage shows no images of the business, products or premises.', 'Add good-quality photos of the premises and products.', [], 0.8, $url)
            : $this->ok('content_no_images', 'Images present', ['images' => $s['images']]);

        return AnalyzerResult::completed($f, $s);
    }
}
