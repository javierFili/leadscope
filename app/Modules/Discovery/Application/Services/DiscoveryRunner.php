<?php

namespace App\Modules\Discovery\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Discovery\Domain\Enums\DiscoveryRunStatus;
use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use App\Modules\Discovery\Events\DiscoveryCompleted;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\DTOs\SourceData;
use App\Modules\Leads\Domain\DTOs\UpsertResult;
use Illuminate\Support\Facades\Log;

/**
 * Executes a run inside the worker:
 * provider search → normalization → duplicate detection → persistence → progress.
 * Idempotent: re-running a run upserts the same results (unique run+external_id).
 */
class DiscoveryRunner
{
    public function __construct(
        private readonly DiscoveryProviderRegistry $providers,
        private readonly CompanyService $companies,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
    ) {}

    public function run(DiscoveryRun $run, ?TrackedProcess $process): void
    {
        if ($run->status->isFinished()) {
            return;
        }
        $run->update(['status' => DiscoveryRunStatus::Running, 'started_at' => $run->started_at ?? now(), 'error_message' => null]);
        $this->tracker->running($process);

        $provider = $this->providers->get($run->provider);
        $policy = $provider->persistencePolicy();
        $result = $provider->search($run->criteria());

        foreach ($result->queries as $q) {
            $run->queries()->create([
                'operation' => $q['operation'], 'request' => $q['request'], 'page_number' => $q['page'],
                'results_count' => $q['results'], 'success' => $q['success'], 'error_message' => $q['error'], 'duration_ms' => $q['duration_ms'],
            ]);
        }

        $total = count($result->places);
        $this->tracker->running($process, $total);
        $created = [];
        $counts = ['created' => 0, 'updated' => 0, 'pending' => 0];

        foreach ($result->places as $i => $place) {
            $source = new SourceData($run->provider, 'provider', $place->externalId, $place->snapshot, $policy->attribution, $policy->expiresAt(), $run->id);
            $upsert = $this->companies->upsertFromProvider($place->company, $source);

            $action = match ($upsert->action) {
                UpsertResult::CREATED => DiscoveryResultItem::ACTION_CREATED,
                UpsertResult::UPDATED => DiscoveryResultItem::ACTION_UPDATED,
                default => DiscoveryResultItem::ACTION_PENDING,
            };
            $counts[$action === DiscoveryResultItem::ACTION_PENDING ? 'pending' : $upsert->action]++;
            if ($upsert->action === UpsertResult::CREATED) {
                $created[] = $upsert->company->id;
            }

            $run->results()->updateOrCreate(['external_id' => $place->externalId], [
                'name' => $place->company->name,
                'address' => $place->company->formattedAddress,
                // The candidate is only needed to resolve ambiguous matches.
                'candidate' => $action === DiscoveryResultItem::ACTION_PENDING ? $place->company->toArray() : null,
                'candidate_expires_at' => $action === DiscoveryResultItem::ACTION_PENDING ? $policy->expiresAt() : null,
                'match_classification' => $upsert->match->classification->value,
                'match_score' => $upsert->match->score,
                'match_reasons' => $upsert->match->reasons ?: null,
                'matched_company_id' => $upsert->match->company?->id,
                'company_id' => $upsert->company?->id,
                'action' => $action,
            ]);
            $this->tracker->advance($process, $i + 1);
        }

        foreach ($result->filteredOut as $skipped) {
            if ($skipped['external_id'] === '') {
                continue;
            }
            $run->results()->updateOrCreate(['external_id' => $skipped['external_id']], [
                'name' => $skipped['name'] ?: '(unnamed)', 'match_classification' => 'different_company',
                'action' => DiscoveryResultItem::ACTION_SKIPPED, 'skip_reason' => $skipped['reason'],
            ]);
        }

        $status = $result->partial ? DiscoveryRunStatus::Partial : DiscoveryRunStatus::Completed;
        $run->update([
            'status' => $status,
            'results_found' => $total,
            'companies_created' => $counts['created'],
            'companies_updated' => $counts['updated'],
            'pending_review' => $counts['pending'],
            'skipped' => count($result->filteredOut),
            'requests_made' => $result->requestsMade(),
            'finished_at' => now(),
            'error_message' => $result->partial ? 'Some result pages could not be fetched.' : null,
        ]);

        $summary = ':found found · :new new · :updated updated · :review to review';
        $summaryParams = ['found' => $total, 'new' => $counts['created'], 'updated' => $counts['updated'], 'review' => $counts['pending']];
        $this->tracker->complete($process, $summary, $summaryParams);
        $this->activity->log('Discovery', 'discovery.completed', 'Discovery “:label” finished: :found found · :new new · :updated updated · :review to review', 'discovery_run', $run->id, properties: $counts, userId: $run->user_id, replace: ['label' => $run->label] + $summaryParams);
        Log::channel('discovery')->info('discovery.completed', ['run' => $run->uuid] + $counts);

        DiscoveryCompleted::dispatch($run, $created);
    }

    public function fail(DiscoveryRun $run, ?TrackedProcess $process, string $error): void
    {
        $run->update(['status' => DiscoveryRunStatus::Failed, 'error_message' => mb_substr($error, 0, 1000), 'finished_at' => now()]);
        $this->tracker->fail($process, $error);
        $this->activity->log('Discovery', 'discovery.failed', 'Discovery “:label” failed: :error', 'discovery_run', $run->id, userId: $run->user_id, level: 'error', replace: ['label' => $run->label, 'error' => mb_substr($error, 0, 200)]);
        Log::channel('discovery')->error('discovery.failed', ['run' => $run->uuid, 'error' => $error]);
    }
}
