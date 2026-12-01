<?php

namespace App\Modules\Discovery\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\Enums\DiscoveryRunStatus;
use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use App\Modules\Discovery\Jobs\RunDiscoveryJob;
use App\Modules\Integrations\Application\BudgetGuard;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\DTOs\SourceData;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Entry point used by controllers: validates business preconditions and queues the run. */
class DiscoveryService
{
    public function __construct(
        private readonly DiscoveryProviderRegistry $providers,
        private readonly UsageRecorder $usage,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
        private readonly CompanyService $companies,
        private readonly CorrelationContext $correlation,
        private readonly BudgetGuard $budget,
    ) {}

    public function start(DiscoveryCriteria $criteria, ?string $providerName = null): DiscoveryRun
    {
        $providerName ??= (string) settings('discovery.active_provider', config('discovery.default_provider'));
        $provider = $this->providers->get($providerName);

        if (! $provider->isAvailable()) {
            throw new BusinessRuleException('The discovery provider [:provider] is not configured. Set its API key in .env (see Integrations).', 'provider_not_configured', [], ['provider' => $providerName]);
        }
        $this->usage->assertWithinMonthlyLimit($providerName, (int) settings('discovery.monthly_request_limit', 0), $provider->estimatedRequests($criteria->maxResults, $criteria));
        // Fail fast when the provider or global monthly budget is already used up (each request is checked again by the client).
        $this->budget->assertCanSpend($providerName);

        return DB::transaction(function () use ($criteria, $providerName) {
            $run = DiscoveryRun::create([
                'user_id' => Auth::id(),
                'provider' => $providerName,
                'status' => DiscoveryRunStatus::Queued,
                'criteria' => $criteria->toArray(),
                'label' => $criteria->label(),
                'max_results' => $criteria->maxResults,
                'correlation_id' => $this->correlation->get(),
            ]);
            $process = $this->tracker->start('Discovery', 'discovery_run', 'Discovery: :label', 'discovery_run', $run->id, labelParams: ['label' => $run->label]);
            $run->update(['tracked_process_id' => $process->id]);
            $this->activity->log('Discovery', 'discovery.started', 'Discovery started: :label', 'discovery_run', $run->id, replace: ['label' => $run->label]);

            $job = new RunDiscoveryJob($run->id);
            $job->processId = $process->id;
            $job->correlationId = $this->correlation->get();
            dispatch($job); // queued after commit (after_commit = true)

            return $run;
        });
    }

    /** Human decision on an ambiguous (possible) match. */
    public function resolve(DiscoveryResultItem $item, string $decision): DiscoveryResultItem
    {
        if ($item->action !== DiscoveryResultItem::ACTION_PENDING) {
            throw new BusinessRuleException('This result has already been resolved.', 'already_resolved');
        }
        if (in_array($decision, ['create', 'link'], true) && ! $item->candidate) {
            throw new BusinessRuleException('The provider data for this result expired (retention policy). Run the search again.', 'candidate_expired');
        }

        return DB::transaction(function () use ($item, $decision) {
            $run = $item->run;
            $provider = $this->providers->get($run->provider);
            $policy = $provider->persistencePolicy();
            $source = new SourceData($run->provider, 'provider', $item->external_id, null, $policy->attribution, $policy->expiresAt(), $run->id);

            $attributes = ['resolved_by' => Auth::id(), 'resolved_at' => now()];
            switch ($decision) {
                case 'create':
                    $company = $this->companies->createFromReviewedCandidate(CompanyData::fromArray($item->candidate), $source);
                    $item->update($attributes + ['action' => DiscoveryResultItem::ACTION_CREATED, 'company_id' => $company->id]);
                    $run->increment('companies_created');
                    break;
                case 'link':
                    $target = Company::findOrFail($item->matched_company_id);
                    $company = $this->companies->linkReviewedCandidate($target, CompanyData::fromArray($item->candidate), $source);
                    $item->update($attributes + ['action' => DiscoveryResultItem::ACTION_LINKED, 'company_id' => $company->id]);
                    $run->increment('companies_updated');
                    break;
                case 'ignore':
                    $item->update($attributes + ['action' => DiscoveryResultItem::ACTION_IGNORED]);
                    break;
                default:
                    throw new BusinessRuleException('Unknown decision.');
            }
            $run->decrement('pending_review');
            $this->activity->log('Discovery', 'discovery.match_resolved', 'Possible duplicate “:name” resolved: :decision', 'discovery_run', $run->id, $item->company_id, replace: ['name' => $item->name, 'decision' => ['t' => $decision]]);

            return $item->fresh();
        });
    }
}
