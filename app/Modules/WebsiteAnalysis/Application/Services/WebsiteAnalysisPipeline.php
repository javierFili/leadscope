<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Integrations\Infrastructure\PageSpeed\PageSpeedClient;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\WebsiteAnalysis\Application\Security\SafeHttpFetcher;
use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use App\Modules\WebsiteAnalysis\Domain\Enums\AnalysisStatus;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysisRun;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The steps executed by the analysis jobs. Each step is idempotent. */
class WebsiteAnalysisPipeline
{
    public function __construct(
        private readonly SafeHttpFetcher $fetcher,
        private readonly HomepageInspector $inspector,
        private readonly ContactDetailsExtractor $details,
        private readonly PageSpeedClient $pagespeed,
        private readonly PageSpeedNormalizer $normalizer,
        private readonly AnalysisEvidenceBuilder $evidence,
        private readonly FindingRulesEngine $rules,
        private readonly CompanyService $companies,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
    ) {}

    /** Steps 2-3: validate URL (SSRF), check the domain is reachable, collect homepage signals. */
    public function prepare(WebsiteAnalysis $analysis, ?TrackedProcess $process): bool
    {
        if ($analysis->status->isFinished()) {
            return false;
        }
        $analysis->update(['status' => AnalysisStatus::Running, 'started_at' => $analysis->started_at ?? now()]);
        $this->tracker->running($process);

        try {
            $page = $this->fetcher->fetch($analysis->requested_url);
        } catch (BusinessRuleException $e) {
            $this->fail($analysis, $process, $e->getMessage());

            return false;
        }

        $analysis->update(['final_url' => $page->finalUrl, 'homepage_signals' => $this->inspector->inspect($page)]);
        $this->collectBusinessDetails($analysis, $page);
        $this->tracker->advance($process, 1);

        return true;
    }

    /**
     * Step 3b: VAT number and e-mails published on the site, stored only where the company has none.
     * If the homepage does not show them, at most two same-site pages (contacts, legal notes) are
     * read with the same SSRF-safe fetcher. Never blocks the analysis.
     */
    private function collectBusinessDetails(WebsiteAnalysis $analysis, FetchedPage $homepage): void
    {
        try {
            $company = $analysis->company;
            $italian = in_array(strtoupper((string) $company->country), ['IT', ''], true);
            $needVat = $italian && ($company->vat_number === null || $company->vat_number === '');
            $needTax = ! $italian && ($company->tax_id === null || $company->tax_id === '');
            $needEmail = ! $company->contacts()->where('type', ContactType::Email)->exists();
            if (! $needVat && ! $needTax && ! $needEmail) {
                return;
            }

            $vat = $vatUrl = $emailsUrl = $tax = $taxUrl = null;
            $emails = [];
            $found = $this->details->extract($homepage, $company->country);
            $candidates = $found['candidate_pages'];
            $page = $homepage;
            for ($i = 0; ; $i++) {
                if ($vat === null && $found['vat_number'] !== null) {
                    [$vat, $vatUrl] = [$found['vat_number'], $page->finalUrl];
                }
                if ($tax === null && ($found['tax_id'] ?? null) !== null) {
                    [$tax, $taxUrl] = [$found['tax_id'], $page->finalUrl];
                }
                if ($emails === [] && $found['emails'] !== []) {
                    [$emails, $emailsUrl] = [$found['emails'], $page->finalUrl];
                }
                if (((! $needVat || $vat !== null) && (! $needTax || $tax !== null) && (! $needEmail || $emails !== [])) || ! isset($candidates[$i])) {
                    break;
                }
                try {
                    $page = $this->fetcher->fetch($candidates[$i], 8);
                    $found = $this->details->extract($page, $company->country);
                } catch (Throwable) {
                    $found = ['emails' => [], 'vat_number' => null, 'tax_id' => null];
                }
            }

            $added = $this->companies->recordWebsiteDetails($company, $needVat ? $vat : null, $vatUrl, $needEmail ? $emails : [], $emailsUrl);
            if ($needTax && $tax !== null) {
                $added['tax_id'] = $this->companies->recordTaxId($company, $tax, 'website', $taxUrl);
            }
            Log::channel('analysis')->info('analysis.business_details', ['analysis' => $analysis->uuid, 'vat_added' => $added['vat_number'], 'tax_id_added' => $added['tax_id'] ?? false, 'emails_added' => $added['emails'], 'pages_read' => $i + 1]);
        } catch (Throwable $e) {
            Log::channel('analysis')->warning('analysis.business_details_failed', ['analysis' => $analysis->uuid, 'error' => $e->getMessage()]);
        }
    }

    /** Steps 4-8 for one strategy (PageSpeed call, normalization, persistence). */
    public function runStrategy(WebsiteAnalysis $analysis, string $strategy, ?TrackedProcess $process): void
    {
        if ($analysis->status->isFinished()) {
            return;
        }
        $run = WebsiteAnalysisRun::firstOrCreate(
            ['website_analysis_id' => $analysis->id, 'strategy' => $strategy],
            ['status' => 'running', 'url_analyzed' => $analysis->final_url ?? $analysis->requested_url],
        );
        if ($run->status === 'completed') {
            return;
        }
        $run->update(['status' => 'running', 'attempts' => $run->attempts + 1, 'error_message' => null]);
        $started = hrtime(true);

        $psi = $this->pagespeed->run(
            $run->url_analyzed,
            $strategy,
            (array) settings('website_analysis.categories', config('pagespeed.categories')),
            config('pagespeed.locale'),
            (int) settings('website_analysis.timeout', config('pagespeed.timeout')),
        );
        $n = $this->normalizer->normalize($psi);
        if ($n['runtime_error']) {
            $this->failRun($run, 'Lighthouse could not analyze the page: '.$n['runtime_error']);

            return;
        }

        DB::transaction(function () use ($run, $n, $started) {
            $run->metrics()->delete();
            $run->audits()->delete();
            foreach ($n['metrics'] as $m) {
                $run->metrics()->create($m);
            }
            foreach (array_chunk($n['audits'], 200) as $chunk) {
                $run->audits()->insert(array_map(fn ($a) => $a + ['website_analysis_run_id' => $run->id], $chunk));
            }
            $run->update([
                'status' => 'completed',
                'lighthouse_version' => $n['lighthouse_version'],
                'fetched_at' => $n['fetch_time'] ? now()->parse($n['fetch_time']) : now(),
                'performance_score' => $n['scores']['performance'],
                'accessibility_score' => $n['scores']['accessibility'],
                'best_practices_score' => $n['scores']['best_practices'],
                'seo_score' => $n['scores']['seo'],
                'has_field_data' => $n['has_field_data'],
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        });
        $this->tracker->advance($process, ($process?->progress_current ?? 0) + 1);
    }

    public function failRun(WebsiteAnalysisRun $run, string $error): void
    {
        $run->update(['status' => 'failed', 'error_message' => mb_substr($error, 0, 1000)]);
        Log::channel('analysis')->warning('analysis.strategy_failed', ['run' => $run->id, 'strategy' => $run->strategy, 'error' => $error]);
    }

    /** Steps 9-10: findings, status, company indicators, event. */
    public function finalize(WebsiteAnalysis $analysis, ?TrackedProcess $process): void
    {
        if ($analysis->status->isFinished()) {
            return;
        }
        $analysis->load('runs');
        $completed = $analysis->runs->where('status', 'completed')->count();
        $expected = count($analysis->strategies);

        if ($completed === 0) {
            $errors = $analysis->runs->pluck('error_message')->filter()->implode(' | ');
            $this->fail($analysis, $process, $errors ?: 'No PageSpeed strategy could be completed.');

            return;
        }

        DB::transaction(function () use ($analysis, $completed, $expected) {
            $evidence = $this->evidence->build($analysis);
            $analysis->findings()->where('source', 'rules')->delete();
            foreach ($this->rules->evaluate($evidence) as $finding) {
                $analysis->findings()->create($finding + ['company_id' => $analysis->company_id]);
            }
            $analysis->update([
                'status' => $completed === $expected ? AnalysisStatus::Completed : AnalysisStatus::Partial,
                'finished_at' => now(),
                'duration_ms' => $analysis->started_at ? (int) $analysis->started_at->diffInMilliseconds(now()) : null,
                'error_message' => $completed === $expected ? null : 'Some strategies failed: '.$analysis->runs->where('status', '!=', 'completed')->pluck('strategy')->implode(', '),
            ]);
            $this->companies->markAnalyzed($analysis->company);
        });

        $count = $analysis->findings()->count();
        $this->tracker->complete($process, ':count technical findings', ['count' => $count]);
        $this->activity->log('WebsiteAnalysis', 'analysis.completed', 'Website analysis completed (:status): :count findings', 'website_analysis', $analysis->id, $analysis->company_id, userId: $analysis->requested_by, replace: ['status' => ['t' => $analysis->status->value], 'count' => $count]);
        Log::channel('analysis')->info('analysis.completed', ['analysis' => $analysis->uuid, 'status' => $analysis->status->value]);

        WebsiteAnalysisCompleted::dispatch($analysis->fresh());
    }

    public function fail(WebsiteAnalysis $analysis, ?TrackedProcess $process, string $error): void
    {
        $analysis->update(['status' => AnalysisStatus::Failed, 'error_message' => mb_substr($error, 0, 1000), 'finished_at' => now()]);
        $this->tracker->fail($process, $error);
        $this->activity->log('WebsiteAnalysis', 'analysis.failed', 'Website analysis failed: :error', 'website_analysis', $analysis->id, $analysis->company_id, userId: $analysis->requested_by, level: 'error', replace: ['error' => mb_substr($error, 0, 200)]);
        Log::channel('analysis')->error('analysis.failed', ['analysis' => $analysis->uuid, 'error' => $error]);
    }
}
