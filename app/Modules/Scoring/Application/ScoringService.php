<?php

namespace App\Modules\Scoring\Application;

use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;
use App\Modules\Scoring\Domain\Models\ScoreProfile;
use App\Modules\Scoring\Domain\Models\ScoreResult;
use App\Modules\WebsiteAnalysis\Application\Services\AnalysisEvidenceBuilder;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Illuminate\Support\Facades\DB;

class ScoringService
{
    public function __construct(
        private readonly ScoreProfileRepository $profiles,
        private readonly WebsiteScoreCalculator $website,
        private readonly OpportunityScoreCalculator $opportunity,
        private readonly AnalysisEvidenceBuilder $evidence,
        private readonly AiAnalysisService $ai,
        private readonly CompanyService $companies,
        private readonly ActivityLogger $activity,
    ) {}

    public function scoreWebsite(WebsiteAnalysis $analysis): ScoreResult
    {
        $profile = $this->profiles->get('website');
        $breakdown = $this->website->calculate($this->evidence->build($analysis), $profile->weights());
        $result = $this->persist($analysis->company, $profile, 'website', $breakdown, $analysis->id);
        $this->companies->recordScores($analysis->company, $breakdown->score, null);

        return $result;
    }

    public function scoreOpportunity(Company $company): ScoreResult
    {
        $profile = $this->profiles->get('opportunity');
        $analysis = WebsiteAnalysis::query()->where('company_id', $company->id)->whereIn('status', ['completed', 'partial'])->latest('id')->first();
        $websiteResult = $analysis ? ScoreResult::query()->where('website_analysis_id', $analysis->id)->where('type', 'website')->latest('id')->first() : null;
        $signals = $analysis?->homepage_signals ?? [];
        $evidence = $analysis ? $this->evidence->build($analysis) : null;
        $viewport = $evidence['strategies']['mobile']['audits']['viewport'] ?? ($signals['viewport_meta'] ?? null);
        $opps = $this->ai->latestResult($company, AiAnalysisType::BusinessOpportunities);

        $input = [
            'website_score' => $websiteResult?->score,
            'has_website' => (bool) $company->website,
            'findings' => $analysis ? $analysis->findings()->where('source', 'rules')->selectRaw('severity, count(*) c')->groupBy('severity')->pluck('c', 'severity')->map(fn ($c) => (int) $c)->all() : null,
            'ai_opportunities' => $opps?->result?->result['opportunities'] ?? null,
            'https' => $signals['https'] ?? null,
            'viewport_ok' => $viewport,
            'has_phone' => $company->phone_normalized !== null,
            'has_email' => $company->email !== null,
            'website_coverage' => $websiteResult?->coverage,
            'category' => $company->business_category,
        ];

        $breakdown = $this->opportunity->calculate($input, $profile->weights());
        $result = $this->persist($company, $profile, 'opportunity', $breakdown, $analysis?->id);
        $this->companies->recordScores($company, null, $breakdown->score);

        return $result;
    }

    private function persist(Company $company, ScoreProfile $profile, string $type, ScoreBreakdown $b, ?int $analysisId): ScoreResult
    {
        return DB::transaction(function () use ($company, $profile, $type, $b, $analysisId) {
            $result = ScoreResult::create([
                'company_id' => $company->id, 'score_profile_id' => $profile->id, 'profile_version' => $profile->version,
                'type' => $type, 'score' => $b->score, 'coverage' => $b->coverage, 'website_analysis_id' => $analysisId,
                'reasons' => $b->reasons ?: null, 'calculated_at' => now(),
            ]);
            $result->factors()->createMany($b->factors);
            $this->activity->log('Scoring', "score.{$type}", ':type score calculated: :score/100 (coverage :coverage%)', 'score_result', $result->id, $company->id, userId: null, replace: ['type' => ['t' => ucfirst($type)], 'score' => $b->score ?? 'n/a', 'coverage' => $b->coverage]);

            return $result;
        });
    }
}
