<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\DTOs\FindingData;
use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\SecurityAssessment\Domain\Contracts\ReputationProvider;

/** Domain/URL reputation through a configurable provider. Without one: "not_configured", never a guess. */
class ReputationAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'reputation';

    protected const CATEGORY = 'reputation';

    protected const VERSION = '1.0';

    public function __construct(private readonly ReputationProvider $provider) {}

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        if (! $this->provider->isConfigured()) {
            return AnalyzerResult::notConfigured(__('No reputation provider is configured (GOOGLE_WEB_RISK_API_KEY).'), [
                new FindingData('reputation_listed', self::CATEGORY, CheckStatus::NotConfigured, Severity::Info, 'Domain reputation', 'No reputation provider is configured, so the domain was not checked against threat lists.', '', [], 0.0),
            ]);
        }
        $url = $context->homepage()->page?->finalUrl ?? $context->targetUrl();
        try {
            $verdict = $this->provider->check($url);
        } catch (IntegrationException $e) {
            return AnalyzerResult::error($e->getMessage());
        }
        $finding = $verdict->listed
            ? $this->issue('reputation_listed', Severity::Critical, 'Site listed as dangerous', ':provider lists the site for: :threats. Browsers may show a warning page to visitors.',
                'Clean the site (malware, compromised pages), then request a review from the provider.', ['provider' => $verdict->provider, 'threats' => $verdict->threats], 1.0, $url, null, ['provider' => $verdict->provider, 'threats' => implode(', ', $verdict->threats)])
            : $this->ok('reputation_listed', 'Not listed by the reputation provider', ['provider' => $verdict->provider], 1.0, $url);

        return AnalyzerResult::completed([$finding], ['provider' => $verdict->provider, 'listed' => $verdict->listed, 'threats' => $verdict->threats]);
    }
}
