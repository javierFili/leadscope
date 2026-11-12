<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Application\Support\HtmlDocument;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAudit;
use DOMElement;

/**
 * Basic automated checks inspired by WCAG on the homepage HTML. Automated
 * checks can never prove WCAG conformance or non-conformance: results are
 * indicators that a manual audit would confirm.
 */
class AccessibilityAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'accessibility';

    protected const CATEGORY = 'accessibility';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $html = $context->homepageHtml();
        if (! $html) {
            return AnalyzerResult::notAvailable(__('The homepage HTML is not available: :error', ['error' => $context->homepageHtmlError()]));
        }
        $url = $html->url;
        $f = [];
        $wcag = 'https://www.w3.org/WAI/WCAG22/quickref/';

        $images = $html->count('//img');
        $noAlt = $html->count('//img[not(@alt)]');
        $f[] = $noAlt > 0
            ? $this->issue('a11y_images_alt', $noAlt >= 4 ? Severity::Medium : Severity::Low, 'Images without text alternative', ':count image(s) have no alt attribute (WCAG 1.1.1).', 'Add alt text to informative images and alt="" to decorative ones.', ['without_alt' => $noAlt, 'images' => $images], 1.0, $url, $wcag.'#non-text-content', ['count' => $noAlt])
            : ($images ? $this->ok('a11y_images_alt', 'Images have text alternatives', ['images' => $images]) : $this->notApplicable('a11y_images_alt', 'Image text alternatives', 'No images on the homepage.'));

        $unlabeled = $this->unlabeledFields($html);
        $fields = $html->count("//input[not(@type='hidden' or @type='submit' or @type='button' or @type='image' or @type='reset')]|//select|//textarea");
        $f[] = $unlabeled
            ? $this->issue('a11y_form_labels', Severity::Medium, 'Form fields without labels', ':count form field(s) have no associated label or accessible name (WCAG 1.3.1 / 4.1.2).', 'Associate a <label for> or aria-label with every field.', ['fields' => $unlabeled], 1.0, $url, $wcag.'#labels-or-instructions', ['count' => count($unlabeled)])
            : ($fields ? $this->ok('a11y_form_labels', 'Form fields are labelled', ['fields' => $fields]) : $this->notApplicable('a11y_form_labels', 'Form labels', 'No form fields on the homepage.'));

        $levels = array_map(fn ($n) => (int) substr($n->nodeName, 1), $html->elements('//h1|//h2|//h3|//h4|//h5|//h6'));
        $skips = 0;
        for ($i = 1; $i < count($levels); $i++) {
            $skips += $levels[$i] > $levels[$i - 1] + 1 ? 1 : 0;
        }
        $f[] = (! $levels || $skips || ($levels[0] ?? 1) !== 1)
            ? $this->issue('a11y_heading_order', Severity::Low, 'Heading structure not sequential', 'Headings are missing or skip levels (:count skip(s)), which hinders screen-reader navigation (WCAG 1.3.1).', 'Start with one H1 and nest H2/H3 in order.', ['levels' => array_slice($levels, 0, 30)], 0.9, $url, $wcag.'#info-and-relationships', ['count' => $skips])
            : $this->ok('a11y_heading_order', 'Heading structure sequential');

        $lang = trim($html->string('//html/@lang'));
        $f[] = $lang === ''
            ? $this->issue('a11y_lang_missing', Severity::Medium, 'Page language not declared', 'The <html> element has no lang attribute (WCAG 3.1.1), so screen readers may use the wrong pronunciation.', 'Add lang="it" (or the page language) to <html>.', [], 1.0, $url, $wcag.'#language-of-page')
            : $this->ok('a11y_lang_missing', 'Page language declared', ['lang' => $lang]);

        $unnamed = 0;
        foreach ($html->elements('//a[@href]|//button') as $el) {
            if (! $this->hasAccessibleName($html, $el)) {
                $unnamed++;
            }
        }
        $f[] = $unnamed
            ? $this->issue('a11y_unnamed_controls', Severity::Medium, 'Links or buttons without accessible name', ':count link(s)/button(s) have no text, aria-label or image alt (WCAG 2.4.4 / 4.1.2).', 'Give icon links and buttons a visible text or aria-label.', ['count' => $unnamed], 0.9, $url, $wcag.'#name-role-value', ['count' => $unnamed])
            : $this->ok('a11y_unnamed_controls', 'Links and buttons have accessible names');

        $landmarks = ['main' => $html->count("//main|//*[@role='main']"), 'nav' => $html->count("//nav|//*[@role='navigation']"), 'header' => $html->count('//header'), 'footer' => $html->count('//footer')];
        $f[] = $landmarks['main'] === 0
            ? $this->issue('a11y_landmarks_missing', Severity::Low, 'No main landmark', 'The page has no <main> region, so keyboard and screen-reader users cannot jump to the content.', 'Wrap the main content in <main> and use <nav>, <header>, <footer>.', ['landmarks' => $landmarks], 0.9, $url)
            : $this->ok('a11y_landmarks_missing', 'Semantic landmarks present', ['landmarks' => $landmarks]);

        $positive = $html->count('//*[@tabindex > 0]');
        $f[] = $positive
            ? $this->issue('a11y_positive_tabindex', Severity::Low, 'Positive tabindex values', ':count element(s) use tabindex > 0, which breaks the natural keyboard order (WCAG 2.4.3).', 'Remove positive tabindex values and follow the DOM order.', ['count' => $positive], 1.0, $url, $wcag.'#focus-order', ['count' => $positive])
            : $this->ok('a11y_positive_tabindex', 'No positive tabindex values');

        // Contrast needs rendered styles: use the Lighthouse audit when available.
        $analysis = WebsiteAnalysis::query()->where('company_id', $context->company['id'])->whereIn('status', ['completed', 'partial'])->latest('id')->first();
        $run = $analysis?->runs()->where('status', 'completed')->orderByRaw("strategy = 'mobile' desc")->first();
        $contrast = $run ? WebsiteAudit::query()->where('website_analysis_run_id', $run->id)->where('audit_id', 'color-contrast')->first() : null;
        if ($contrast && $contrast->passed !== null) {
            $f[] = $contrast->passed
                ? $this->ok('a11y_contrast', 'Sufficient color contrast (Lighthouse)', ['website_analysis' => $analysis->uuid])
                : $this->issue('a11y_contrast', Severity::Medium, 'Insufficient color contrast', 'Lighthouse found text with insufficient contrast against its background (WCAG 1.4.3).', 'Increase the contrast of text and background colors to at least 4.5:1.', ['audit' => 'color-contrast', 'website_analysis' => $analysis->uuid], 1.0, $url, $wcag.'#contrast-minimum');
        } else {
            $f[] = $this->unavailable('a11y_contrast', 'Color contrast', 'Contrast requires rendered styles; no Lighthouse accessibility result is available.');
        }

        return AnalyzerResult::completed($f, [
            'note' => 'Automated checks cannot determine WCAG conformance.',
            'lighthouse_accessibility_score' => $run?->accessibility_score, 'landmarks' => $landmarks, 'images' => $images, 'form_fields' => $fields,
        ]);
    }

    /** @return list<string> */
    private function unlabeledFields(HtmlDocument $html): array
    {
        $labelsFor = array_map(fn ($l) => $l->getAttribute('for'), $html->elements('//label[@for]'));
        $out = [];
        foreach ($html->elements("//input[not(@type='hidden' or @type='submit' or @type='button' or @type='image' or @type='reset')]|//select|//textarea") as $el) {
            $id = $el->getAttribute('id');
            $named = ($id !== '' && in_array($id, $labelsFor, true)) || trim($el->getAttribute('aria-label')) !== '' || $el->hasAttribute('aria-labelledby') || trim($el->getAttribute('title')) !== '';
            $wrapped = $html->query('ancestor::label', $el)->length > 0;
            if (! $named && ! $wrapped) {
                $out[] = $el->nodeName.($el->getAttribute('name') ? '[name='.mb_substr($el->getAttribute('name'), 0, 40).']' : '');
            }
        }

        return array_slice($out, 0, 20);
    }

    private function hasAccessibleName(HtmlDocument $html, DOMElement $el): bool
    {
        if (HtmlDocument::clean($el->textContent) !== '' || trim($el->getAttribute('aria-label')) !== '' || $el->hasAttribute('aria-labelledby') || trim($el->getAttribute('title')) !== '') {
            return true;
        }
        foreach ($html->query('.//img[@alt]|.//svg[@aria-label]|.//*[@aria-label]', $el) as $child) {
            if ($child instanceof DOMElement && trim($child->getAttribute('alt').$child->getAttribute('aria-label')) !== '') {
                return true;
            }
        }

        return false;
    }
}
