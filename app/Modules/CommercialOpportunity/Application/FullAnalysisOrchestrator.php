<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\Assessments\Application\Services\AssessmentService;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Integrations\Infrastructure\PageSpeed\PageSpeedClient;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Services\WebsiteAnalysisService;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;

/**
 * "Run all available analyses": queues only what is missing or expired.
 * Website Analysis (PageSpeed) → Technical Assessment runs automatically after it;
 * Security Assessment; Opportunity analysis recalculates after every result.
 */
class FullAnalysisOrchestrator
{
    public function __construct(
        private readonly AssessmentService $assessments,
        private readonly WebsiteAnalysisService $websiteAnalysis,
        private readonly PageSpeedClient $pagespeed,
        private readonly OpportunityAnalysisService $opportunities,
    ) {}

    /** @return array<string, array{status: string, reason?: string}> */
    public function run(Company $company): array
    {
        $result = [];
        if (! $company->website) {
            foreach (['website_analysis', 'security', 'technical'] as $k) {
                $result[$k] = ['status' => 'skipped', 'reason' => 'This company has no website to analyze.'];
            }
        } else {
            $result['website_analysis'] = $this->websiteAnalysis($company);
            $result['security'] = $this->assessment($company, 'security');
            $result['technical'] = $result['website_analysis']['status'] === 'queued'
                ? ['status' => 'scheduled', 'reason' => 'Runs automatically when the Website Analysis finishes.']
                : $this->assessment($company, 'technical');
        }
        try {
            $this->opportunities->request($company, 'run_all');
            $result['opportunity'] = ['status' => 'queued'];
        } catch (BusinessRuleException $e) {
            $result['opportunity'] = ['status' => 'skipped', 'reason' => $e->getMessage()];
        }

        return $result;
    }

    private function websiteAnalysis(Company $company): array
    {
        if (! $this->pagespeed->isConfigured()) {
            return ['status' => 'not_configured', 'reason' => 'Google PageSpeed Insights is not configured. Set PAGESPEED_API_KEY in .env.'];
        }
        $days = (int) settings('website_analysis.reanalysis_days', 30);
        $recent = WebsiteAnalysis::query()->where('company_id', $company->id)->whereIn('status', ['completed', 'partial'])->where('finished_at', '>=', now()->subDays($days))->exists();
        if ($recent) {
            return ['status' => 'reused', 'reason' => 'A recent Website Analysis is still valid.'];
        }
        try {
            $this->websiteAnalysis->request($company);

            return ['status' => 'queued'];
        } catch (BusinessRuleException $e) {
            return ['status' => 'skipped', 'reason' => $e->getMessage()];
        }
    }

    private function assessment(Company $company, string $type): array
    {
        try {
            $a = $this->assessments->request($company, $type, 'run_all', reuseValid: true);

            return $a->wasRecentlyCreated ? ['status' => 'queued'] : ['status' => 'reused', 'reason' => 'A valid previous result exists.'];
        } catch (BusinessRuleException $e) {
            return ['status' => 'skipped', 'reason' => $e->getMessage()];
        }
    }
}
