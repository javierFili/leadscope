<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Integrations\Infrastructure\PageSpeed\PageSpeedClient;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Domain\Enums\AnalysisStatus;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Jobs\FinalizeWebsiteAnalysisJob;
use App\Modules\WebsiteAnalysis\Jobs\PrepareWebsiteAnalysisJob;
use App\Modules\WebsiteAnalysis\Jobs\RunPageSpeedStrategyJob;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class WebsiteAnalysisService
{
    public function __construct(
        private readonly PageSpeedClient $pagespeed,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
        private readonly CorrelationContext $correlation,
    ) {}

    public function request(Company $company): WebsiteAnalysis
    {
        if (! $company->website) {
            throw new BusinessRuleException('This company has no website to analyze.', 'no_website');
        }
        if (! $this->pagespeed->isConfigured()) {
            throw new BusinessRuleException('Google PageSpeed Insights is not configured. Set PAGESPEED_API_KEY in .env.', 'provider_not_configured');
        }
        $active = WebsiteAnalysis::query()->where('company_id', $company->id)
            ->whereIn('status', [AnalysisStatus::Queued, AnalysisStatus::Running])->exists();
        if ($active) {
            throw new BusinessRuleException('An analysis for this company is already in progress.', 'analysis_in_progress');
        }

        $strategies = array_values(array_filter([
            settings('website_analysis.strategy_mobile', true) ? 'mobile' : null,
            settings('website_analysis.strategy_desktop', true) ? 'desktop' : null,
        ])) ?: ['mobile'];

        return DB::transaction(function () use ($company, $strategies) {
            $analysis = WebsiteAnalysis::create([
                'company_id' => $company->id,
                'requested_url' => $company->website,
                'status' => AnalysisStatus::Queued,
                'analysis_version' => WebsiteAnalysis::VERSION,
                'strategies' => $strategies,
                'requested_by' => Auth::id(),
                'correlation_id' => $this->correlation->get(),
            ]);
            // Steps: homepage check + one per strategy + finalize (measurable progress).
            $process = $this->tracker->start('WebsiteAnalysis', 'website_analysis', 'Website analysis: :name', 'website_analysis', $analysis->id, $company->id, count($strategies) + 2, ['name' => $company->name]);
            $analysis->update(['tracked_process_id' => $process->id]);
            $this->activity->log('WebsiteAnalysis', 'analysis.requested', 'Website analysis requested for :url', 'website_analysis', $analysis->id, $company->id, replace: ['url' => $company->website]);

            $jobs = [new PrepareWebsiteAnalysisJob($analysis->id)];
            foreach ($strategies as $strategy) {
                $jobs[] = new RunPageSpeedStrategyJob($analysis->id, $strategy);
            }
            $jobs[] = new FinalizeWebsiteAnalysisJob($analysis->id);
            foreach ($jobs as $job) {
                $job->processId = $process->id;
                $job->correlationId = $this->correlation->get();
            }
            Bus::chain($jobs)->onQueue('analysis')->dispatch();

            return $analysis;
        });
    }
}
