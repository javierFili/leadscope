<?php

namespace App\Modules\AIAnalysis\Application\Services;

use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisStatus;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Jobs\RunAiAnalysisJob;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AiAnalysisService
{
    /** Types that interpret a technical analysis and therefore require one. */
    private const REQUIRES_WEBSITE_ANALYSIS = [AiAnalysisType::WebsiteFindings, AiAnalysisType::BusinessOpportunities];

    public function __construct(
        private readonly StructuredGeneratorInterface $generator,
        private readonly ProcessTracker $tracker,
        private readonly CorrelationContext $correlation,
    ) {}

    /** @param array<string, mixed> $context */
    public function request(AiAnalysisType $type, Company $company, ?WebsiteAnalysis $analysis = null, array $context = []): AiAnalysis
    {
        if (! $this->generator->isConfigured()) {
            throw new BusinessRuleException('The AI provider [:provider] is not configured. Set its API key in .env (see Integrations).', 'provider_not_configured', [], ['provider' => $this->generator->providerName()]);
        }
        $tier = $context['tier'] ?? (string) settings('ai.default_tier', config('llm.default_tier'));
        if (! in_array($tier, ['basic', 'standard', 'deep'], true)) {
            throw new BusinessRuleException('Unknown analysis tier.', 'invalid_tier');
        }
        $analysis ??= $this->latestUsableAnalysis($company);
        if (! $analysis && in_array($type, self::REQUIRES_WEBSITE_ANALYSIS, true)) {
            throw new BusinessRuleException('Run a website analysis before requesting this AI analysis.', 'analysis_required');
        }

        return DB::transaction(function () use ($type, $company, $analysis, $context, $tier) {
            $ai = AiAnalysis::create([
                'company_id' => $company->id,
                'website_analysis_id' => $analysis?->id,
                'type' => $type,
                'status' => AiAnalysisStatus::Queued,
                'provider' => $this->generator->providerName(),
                'tier' => $tier,
                'language' => $context['language'] ?? settings('ai.output_language', 'es'),
                'context' => $context ?: null,
                'requested_by' => Auth::id(),
                'correlation_id' => $this->correlation->get(),
            ]);
            $process = $this->tracker->start('AIAnalysis', $type->value, 'AI :type: :name', 'ai_analysis', $ai->id, $company->id, labelParams: ['type' => ['t' => $type->label()], 'name' => $company->name]);
            $ai->update(['tracked_process_id' => $process->id]);

            $job = new RunAiAnalysisJob($ai->id);
            $job->processId = $process->id;
            $job->correlationId = $this->correlation->get();
            dispatch($job);

            return $ai;
        });
    }

    /** Findings + opportunities + executive summary for one technical analysis (independent jobs). */
    public function requestFullAnalysis(WebsiteAnalysis $analysis): array
    {
        $company = $analysis->company;

        return array_map(fn (AiAnalysisType $t) => $this->request($t, $company, $analysis), [
            AiAnalysisType::WebsiteFindings, AiAnalysisType::BusinessOpportunities, AiAnalysisType::ExecutiveSummary,
        ]);
    }

    public function latestUsableAnalysis(Company $company): ?WebsiteAnalysis
    {
        return WebsiteAnalysis::query()->where('company_id', $company->id)->whereIn('status', ['completed', 'partial'])->latest('id')->first();
    }

    public function latestResult(Company $company, AiAnalysisType $type): ?AiAnalysis
    {
        return AiAnalysis::query()->where('company_id', $company->id)->where('type', $type)
            ->where('status', AiAnalysisStatus::Completed)->with('result')->latest('id')->first();
    }
}
