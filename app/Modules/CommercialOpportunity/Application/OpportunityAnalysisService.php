<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use App\Modules\CommercialOpportunity\Events\OpportunityAnalysisCompleted;
use App\Modules\CommercialOpportunity\Jobs\RecalculateOpportunityJob;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * facts → signals → services → Business Opportunity Score → persisted analysis.
 * Re-running with the same inputs does not create a duplicate analysis.
 */
class OpportunityAnalysisService
{
    public const PROFILE = 'business_opportunity';

    public function __construct(
        private readonly OpportunityFactsBuilder $facts,
        private readonly SignalDetector $detector,
        private readonly ServiceRecommender $recommender,
        private readonly BusinessOpportunityScoreCalculator $calculator,
        private readonly CatalogSynchronizer $catalog,
        private readonly ScoreProfileRepository $profiles,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
        private readonly CorrelationContext $correlation,
    ) {}

    /** Queues a recalculation (tracked in the dashboard). */
    public function request(Company $company, string $trigger = 'manual'): TrackedProcess
    {
        $active = TrackedProcess::query()->active()->where('type', 'opportunity_analysis')->where('company_id', $company->id)->exists();
        if ($active) {
            throw new BusinessRuleException('An opportunity analysis is already in progress for this company.', 'opportunity_in_progress');
        }
        $process = $this->tracker->start('CommercialOpportunity', 'opportunity_analysis', 'Opportunity analysis: :name', 'company', $company->id, $company->id, 1, ['name' => $company->name]);
        $job = new RecalculateOpportunityJob($company->id, $trigger, Auth::id());
        $job->processId = $process->id;
        $job->correlationId = $this->correlation->get();
        dispatch($job);

        return $process;
    }

    public function recalculate(Company $company, string $trigger = 'manual', ?int $userId = null, ?TrackedProcess $process = null): OpportunityAnalysis
    {
        $this->tracker->running($process);
        $this->catalog->ensure();
        $facts = $this->facts->build($company);
        $definitions = SignalDefinition::query()->with('services')->orderBy('id')->get();
        $profile = $this->profiles->get(self::PROFILE);
        $scoringVersion = (string) config('commercial_opportunity.scoring_version');
        $hash = hash('sha256', json_encode([$facts->fingerprint(), $this->catalog->version(), $profile->version, $scoringVersion, config('commercial_opportunity.classification'), config('scoring.category_fit')]));

        $latest = OpportunityAnalysis::query()->where('company_id', $company->id)->where('is_latest', true)->first();
        if ($latest && $latest->input_hash === $hash) {
            $this->tracker->complete($process, 'No changes since the last analysis');

            return $latest;
        }

        $detection = $this->detector->detect($definitions, $facts);
        $services = $this->recommender->recommend($detection['detected'], $facts);
        $breakdown = $this->calculator->calculate($facts, $detection['detected'], $services, $profile->weights());
        $classification = BusinessOpportunityScoreCalculator::classify($breakdown->score);
        $severities = [];
        foreach ($facts->assessments as $snapshot) {
            foreach ($snapshot?->detected ?? [] as $f) {
                $severities[] = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3, 'info' => 4][$f['severity']] ?? 4;
            }
        }
        $factor = fn (string $k) => collect($breakdown->factors)->firstWhere('factor', $k)['value'] ?? null;

        $analysis = DB::transaction(function () use ($company, $facts, $detection, $services, $breakdown, $classification, $severities, $factor, $hash, $profile, $scoringVersion, $trigger, $userId) {
            OpportunityAnalysis::query()->where('company_id', $company->id)->where('is_latest', true)->update(['is_latest' => false]);
            $analysis = OpportunityAnalysis::create([
                'company_id' => $company->id, 'score' => $breakdown->score, 'classification' => $classification, 'coverage' => $breakdown->coverage,
                'breakdown' => $breakdown->factors,
                'inputs' => [
                    'assessments' => array_map(fn ($s) => $s ? ['uuid' => $s->uuid, 'score' => $s->score, 'coverage' => $s->coverage, 'finished_at' => $s->finishedAt?->toIso8601String(), 'stale' => $s->isStale()] : null, $facts->assessments),
                    'company' => $facts->company,
                    'insufficient_data' => $detection['insufficient'],
                    'not_relevant' => $detection['not_relevant'],
                    'weights' => $profile->weights(),
                ],
                'input_hash' => $hash, 'profile_version' => $profile->version, 'scoring_version' => $scoringVersion,
                'signals_count' => count($detection['detected']), 'services_count' => count($services),
                'max_severity_rank' => $severities ? min($severities) : null,
                'service_potential' => $factor('commercial_potential') !== null ? (int) round($factor('commercial_potential')) : null,
                'data_confidence' => $factor('data_confidence') !== null ? (int) round($factor('data_confidence')) : null,
                'is_latest' => true, 'trigger' => $trigger, 'requested_by' => $userId, 'computed_at' => now(),
            ]);
            foreach ($detection['detected'] as $s) {
                $analysis->signals()->create([
                    'company_id' => $company->id, 'opportunity_signal_definition_id' => $s->definition->id, 'code' => $s->code(), 'name' => $s->definition->name,
                    'category' => $s->definition->category, 'need' => $s->definition->need, 'priority' => $s->definition->priority,
                    'confidence' => $s->confidence, 'relevance' => $s->relevance, 'evidence' => array_slice($s->evidence, 0, 15),
                    'evidence_type' => SignalRuleEvaluator::evidenceType($s->evidence),
                ]);
            }
            foreach ($services as $s) {
                $analysis->services()->create(['commercial_service_id' => $s['service']->id, 'code' => $s['service']->code, 'name' => $s['service']->name, 'priority_score' => $s['priority_score'], 'signal_codes' => $s['signal_codes']]);
            }

            return $analysis;
        });

        $this->tracker->complete($process, ':count opportunity signal(s) detected', ['count' => count($detection['detected'])]);
        $this->activity->log('CommercialOpportunity', 'opportunity.analyzed', 'Business Opportunity Score: :score (:classification), :count signal(s)', 'opportunity_analysis', $analysis->id, $company->id, userId: $userId,
            replace: ['score' => $breakdown->score ?? 'n/a', 'classification' => ['t' => ucfirst(str_replace('_', ' ', $classification))], 'count' => count($detection['detected'])]);
        OpportunityAnalysisCompleted::dispatch($analysis);

        return $analysis;
    }

    public function latest(Company $company): ?OpportunityAnalysis
    {
        return OpportunityAnalysis::query()->where('company_id', $company->id)->where('is_latest', true)->with(['signals', 'services'])->first();
    }
}
