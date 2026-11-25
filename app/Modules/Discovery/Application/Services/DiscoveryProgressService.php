<?php

namespace App\Modules\Discovery\Application\Services;

use App\Modules\Core\Domain\Enums\ProcessStatus;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Discovery\Domain\Enums\DiscoveryRunStatus;
use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Collection;

/**
 * Plain-language progress of a search for users who do not know the system:
 * queued → searching (provider) → saving → analyzing new companies → done.
 *
 * The follow-up work (website analysis, technical assessment, AI) belongs to other
 * modules; it is read from the generic tracked processes of the new companies
 * (Core), so Discovery does not depend on those modules. Nothing is estimated
 * without measurements: the ETA comes from the throughput observed in this batch.
 */
class DiscoveryProgressService
{
    /** Follow-up modules triggered by a new company (email drafts are user actions, not part of it). */
    private const FOLLOW_UP_MODULES = ['WebsiteAnalysis', 'TechnicalAssessment', 'SecurityAssessment', 'AIAnalysis', 'CommercialOpportunity'];

    private const IGNORED_TYPES = ['email_generation'];

    /** A run still queued after this long means no worker is taking jobs. */
    public const QUEUE_STALL_SECONDS = 45;

    /** Follow-up work queued this long with nothing running or finishing means the worker is stopped. */
    public const ANALYSIS_STALL_SECONDS = 150;

    /** Right after the search the follow-up processes may not be registered yet. */
    private const SETTLE_SECONDS = 8;

    /** Stages in which the user still has to wait. */
    public const ACTIVE_STAGES = ['queued', 'searching', 'saving', 'analyzing'];

    /** Runs still finishing (search or analysis of their new companies): the top-bar indicator. */
    private const ACTIVE_WINDOW_HOURS = 6;

    /** @return list<array<string, mixed>> */
    public function active(int $limit = 10): array
    {
        $runs = DiscoveryRun::query()
            ->where(fn ($q) => $q->whereIn('status', [DiscoveryRunStatus::Queued, DiscoveryRunStatus::Running])
                ->orWhere(fn ($q) => $q->where('finished_at', '>=', now()->subHours(self::ACTIVE_WINDOW_HOURS))->where('companies_created', '>', 0)))
            ->latest('id')->limit($limit)->get();
        $processes = TrackedProcess::query()->whereIn('id', $runs->pluck('tracked_process_id')->filter())->get()->keyBy('id');

        $active = [];
        foreach ($runs as $run) {
            $process = $processes[$run->tracked_process_id] ?? null;
            $pipeline = $this->forRun($run, $process);
            if (! in_array($pipeline['stage'], self::ACTIVE_STAGES, true)) {
                continue;
            }
            $active[] = [
                'uuid' => $run->uuid, 'label' => $run->criteria()->label(), 'companies_created' => $run->companies_created,
                'progress' => $process ? ['current' => $process->progress_current, 'total' => $process->progress_total] : null,
                'pipeline' => $pipeline,
            ];
        }

        return $active;
    }

    /** @return array{stage: string, stalled: bool, elapsed_seconds: int, analysis: array<string, mixed>|null} */
    public function forRun(DiscoveryRun $run, ?TrackedProcess $process): array
    {
        $now = now();
        $elapsed = (int) max(0, $run->created_at?->diffInSeconds($now) ?? 0);

        if ($run->status === DiscoveryRunStatus::Queued) {
            return ['stage' => 'queued', 'stalled' => $elapsed > self::QUEUE_STALL_SECONDS, 'elapsed_seconds' => $elapsed, 'analysis' => null];
        }
        if ($run->status === DiscoveryRunStatus::Running) {
            return ['stage' => $process?->progress_total ? 'saving' : 'searching', 'stalled' => false, 'elapsed_seconds' => $elapsed, 'analysis' => null];
        }
        if ($run->status === DiscoveryRunStatus::Failed) {
            return ['stage' => 'failed', 'stalled' => false, 'elapsed_seconds' => $elapsed, 'analysis' => null];
        }

        $analysis = $this->analysis($run);

        return [
            'stage' => $analysis['active'] ? 'analyzing' : 'done',
            'stalled' => $analysis['stalled'],
            'elapsed_seconds' => $elapsed,
            'analysis' => $analysis,
        ];
    }

    /** @return array<string, mixed> */
    private function analysis(DiscoveryRun $run): array
    {
        $now = now();
        $auto = (bool) settings('discovery.auto_analyze_new_companies', false);
        $ids = $run->results()->where('action', DiscoveryResultItem::ACTION_CREATED)->whereNotNull('company_id')->pluck('company_id');
        $withWebsite = $ids->isEmpty() ? collect() : Company::query()->whereIn('id', $ids)->whereNotNull('website')->pluck('id');

        /** @var Collection<int, TrackedProcess> $procs */
        $procs = $ids->isEmpty() ? collect() : TrackedProcess::query()
            ->whereIn('company_id', $ids)->whereIn('module', self::FOLLOW_UP_MODULES)->whereNotIn('type', self::IGNORED_TYPES)
            ->where('created_at', '>=', ($run->finished_at ?? $run->created_at)->copy()->subSeconds(10))
            ->get(['company_id', 'module', 'status', 'created_at', 'started_at', 'finished_at']);

        $isActive = fn (TrackedProcess $p) => in_array($p->status, [ProcessStatus::Queued, ProcessStatus::Running], true);
        $activeCompanies = $procs->filter($isActive)->pluck('company_id')->unique();
        $website = $procs->where('module', 'WebsiteAnalysis');
        $started = $website->pluck('company_id')->unique();
        $failed = $website->where('status', ProcessStatus::Failed)->pluck('company_id')->unique()->count();
        $ready = $started->filter(fn ($id) => ! $activeCompanies->contains($id))->count();
        $total = $started->count();

        // The search just ended and the analyses of new companies are about to be registered.
        $settling = $auto && $withWebsite->isNotEmpty() && $total === 0
            && $run->finished_at !== null && $run->finished_at->diffInSeconds($now) < self::SETTLE_SECONDS;
        $active = $activeCompanies->isNotEmpty() || $settling;

        // ETA from the observed throughput of this batch (needs at least one finished company).
        $eta = null;
        $firstStart = $procs->pluck('started_at')->filter()->min();
        if ($active && $ready > 0 && $firstStart) {
            $eta = (int) round(($total - $ready) * $firstStart->diffInSeconds($now) / $ready);
        }

        // Stalled: work is waiting but nothing runs and nothing has finished recently.
        $queued = $procs->where('status', ProcessStatus::Queued);
        $lastActivity = $procs->map(fn ($p) => $p->finished_at ?? $p->started_at)->filter()->max();
        $stalled = $queued->isNotEmpty()
            && $procs->where('status', ProcessStatus::Running)->isEmpty()
            && $queued->min('created_at')->diffInSeconds($now) > self::ANALYSIS_STALL_SECONDS
            && (! $lastActivity || $lastActivity->diffInSeconds($now) > self::ANALYSIS_STALL_SECONDS);

        return [
            'auto' => $auto,
            'new_companies' => $ids->count(),
            'with_website' => $withWebsite->count(),
            'without_website' => $ids->count() - $withWebsite->count(),
            'total' => $total,
            'ready' => $ready,
            'failed' => $failed,
            'active' => $active,
            'eta_seconds' => $eta,
            'stalled' => $stalled,
        ];
    }
}
