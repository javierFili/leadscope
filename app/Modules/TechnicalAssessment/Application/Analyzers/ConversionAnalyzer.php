<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\TechnicalAssessment\Application\Support\SiteSignals;

/**
 * Conversion and booking paths visible on the homepage (contact, click-to-call,
 * WhatsApp, forms, booking, ordering, menu, CTAs, hours, location). Forms are
 * never submitted and no booking is attempted.
 */
class ConversionAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'conversion';

    protected const CATEGORY = 'conversion';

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
        $conf = $category === null ? 0.7 : 0.9;
        $f = [];

        $f[] = $s['tel_links'] > 0
            ? $this->ok('conv_no_click_to_call', 'Click-to-call available', ['tel_links' => $s['tel_links']])
            : $this->issue('conv_no_click_to_call', Severity::Medium, 'No click-to-call button', 'There is no tel: link, so mobile visitors cannot call with one tap.', 'Add a visible click-to-call button in the header.', ['tel_links' => 0], 1.0, $url);

        $f[] = $s['whatsapp']
            ? $this->ok('conv_no_whatsapp', 'WhatsApp contact available')
            : $this->issue('conv_no_whatsapp', Severity::Info, 'No WhatsApp contact', 'No WhatsApp link (wa.me) was found.', 'Add a WhatsApp Business link if the business uses it.', [], 0.8, $url);

        $f[] = ($s['contact_form'] || $s['mailto_links'] > 0)
            ? $this->ok('conv_no_contact_form', 'Contact form or e-mail link available', ['contact_form' => $s['contact_form'], 'mailto_links' => $s['mailto_links']])
            : $this->issue('conv_no_contact_form', Severity::Low, 'No contact form or e-mail link', 'The homepage offers neither a contact form nor an e-mail link.', 'Add a short contact form (name, e-mail, message) with a privacy notice.', ['forms' => $s['forms']], 0.9, $url);

        if ($relevant('booking')) {
            $hasBooking = $s['booking_link'] || $s['booking_form'] || $s['booking_platform'];
            $f[] = $hasBooking
                ? $this->ok('conv_no_online_booking', 'Online booking path available', ['link' => $s['booking_link'], 'form' => $s['booking_form'], 'platform' => $s['booking_platform']], $conf)
                : $this->issue('conv_no_online_booking', Severity::Medium, 'No online booking', 'No booking link, booking form or booking platform (TheFork, OpenTable, Quandoo...) was found.', 'Offer online booking (own system or platform widget) with a visible "Book" button.', [], $conf, $url);
        } else {
            $f[] = $this->notApplicable('conv_no_online_booking', 'Online booking', 'Not typical for this business category.');
        }

        if ($relevant('ordering')) {
            $f[] = $s['ordering']
                ? $this->ok('conv_no_online_ordering', 'Online ordering available', [], $conf)
                : $this->issue('conv_no_online_ordering', Severity::Low, 'No online ordering', 'No online ordering, delivery or takeaway link was found.', 'Offer online ordering for takeaway/delivery (own system or platform).', [], $conf * 0.9, $url);
        }

        if ($relevant('menu')) {
            if (! $s['menu_link'] && ! $s['menu_on_page']) {
                $f[] = $this->issue('conv_no_digital_menu', Severity::Medium, 'No digital menu', 'No online menu (page, link or menu section) was found.', 'Publish the menu as a mobile-friendly web page and a QR code for the tables.', [], $conf, $url);
            } elseif ($s['menu_pdf_only']) {
                $f[] = $this->issue('conv_no_digital_menu', Severity::Low, 'Menu only as PDF', 'The menu is only available as a PDF file, hard to read on phones and not indexable.', 'Publish the menu as a responsive web page (and keep the PDF for printing).', [], $conf, $url);
            } else {
                $f[] = $this->ok('conv_no_digital_menu', 'Digital menu available', ['menu_link' => $s['menu_link'], 'menu_on_page' => $s['menu_on_page']], $conf);
            }
        }

        $f[] = $s['cta'] > 0
            ? $this->ok('conv_no_cta', 'Calls to action present', ['cta' => $s['cta']], 0.8)
            : $this->issue('conv_no_cta', Severity::Medium, 'No clear call to action', 'No button or link invites the visitor to book, call, order or get in touch.', 'Add one primary call-to-action button above the fold.', [], 0.8, $url);

        if ($relevant('local')) {
            $f[] = $s['opening_hours']
                ? $this->ok('conv_no_opening_hours', 'Opening hours visible', [], 0.8)
                : $this->issue('conv_no_opening_hours', Severity::Low, 'Opening hours not visible', 'No opening hours were found on the homepage or in structured data.', 'Show the opening hours (and keep them consistent with Google Business Profile).', [], 0.8, $url);
            $f[] = $s['map']
                ? $this->ok('conv_no_location', 'Location/map available')
                : $this->issue('conv_no_location', Severity::Low, 'No map or directions link', 'No map or directions link was found.', 'Add a map with a "Get directions" link.', [], 0.8, $url);
        }

        return AnalyzerResult::completed($f, array_intersect_key($s, array_flip(['tel_links', 'mailto_links', 'whatsapp', 'forms', 'contact_form', 'contact_page_link', 'booking_link', 'booking_form', 'booking_platform', 'ordering', 'menu_link', 'menu_pdf_only', 'menu_on_page', 'cta', 'opening_hours', 'map', 'social'])));
    }
}
