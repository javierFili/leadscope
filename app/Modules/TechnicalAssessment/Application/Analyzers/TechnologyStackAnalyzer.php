<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Application\Support\TechnologyDetector;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;

/**
 * Public technology stack (confirmed vs probable). A technology is only called
 * outdated when its version is exposed AND a sourced rule applies.
 */
class TechnologyStackAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'technology';

    protected const CATEGORY = 'technology';

    protected const VERSION = '1.0';

    public function __construct(private readonly TechnologyDetector $detector) {}

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $home = $context->homepage();
        if (! $home->ok()) {
            return AnalyzerResult::notAvailable(__('The homepage could not be fetched: :error', ['error' => (string) $home->error]));
        }
        $tech = $this->detector->detect($home->page, $context->homepageHtml());
        $url = $home->page->finalUrl;
        $by = fn (string $cat) => array_values(array_filter($tech, fn ($t) => $t['category'] === $cat));
        $f = [];

        $outdated = [];
        foreach ($tech as $t) {
            if ($rule = $this->detector->versionRule($t['name'], $t['version'])) {
                $outdated[] = $t + ['rule' => $rule];
                $f[] = $this->issue('tech_outdated_version', Severity::from($rule['severity']), 'Outdated technology version confirmed', ':technology :version: :note', 'Plan an upgrade or migration to a supported version.',
                    ['technology' => $t['name'], 'version' => $t['version'], 'detection' => $t['confidence'], 'reference' => $rule['reference'], 'rule_reviewed_at' => config('technologies.version_rules.reviewed_at')],
                    $t['confidence'] === 'confirmed' ? 1.0 : 0.8, $t['name'], $rule['reference'], ['technology' => $t['name'], 'version' => $t['version'], 'note' => $rule['note']]);
            }
        }
        if (! $outdated) {
            $f[] = $this->ok('tech_outdated_version', 'No exposed version matches a known end-of-life or vulnerability rule', [], 0.7);
        }

        $builders = array_values(array_filter($tech, fn ($t) => in_array($t['name'], (array) config('technical_assessment.site_builders', []), true)));
        $f[] = $builders
            ? $this->issue('tech_site_builder', Severity::Info, 'Site built with a hosted site builder', 'The site appears to use :builder, which limits custom features, integrations and performance tuning.', 'Evaluate a custom site if integrations (booking, ordering, CRM) are needed.', ['builders' => array_column($builders, 'name')], $builders[0]['confidence'] === 'confirmed' ? 0.9 : 0.6, $url, null, ['builder' => $builders[0]['name']])
            : $this->ok('tech_site_builder', 'No hosted site builder detected', [], 0.6);

        $f[] = $by('analytics')
            ? $this->ok('tech_no_analytics', 'Analytics tool detected', ['tools' => array_column($by('analytics'), 'name')], 0.8)
            : $this->issue('tech_no_analytics', Severity::Info, 'No analytics detected', 'No web analytics tool was detected in the homepage source, so visits and conversions may not be measured.', 'Install privacy-compliant analytics (with cookie consent) to measure visits and conversions.', [], 0.6, $url);

        return AnalyzerResult::completed($f, [
            'technologies' => $tech,
            'confirmed' => array_values(array_column(array_filter($tech, fn ($t) => $t['confidence'] === 'confirmed'), 'name')),
            'probable' => array_values(array_column(array_filter($tech, fn ($t) => $t['confidence'] === 'probable'), 'name')),
            'by_category' => collect($tech)->groupBy('category')->map(fn ($g) => $g->pluck('name')->all())->all(),
        ]);
    }
}
