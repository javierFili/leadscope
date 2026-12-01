<?php

namespace App\Modules\Integrations\Application;

use Closure;

/**
 * Who is paying for the provider calls made right now: the company being worked on,
 * the AI analysis and its tier. Set by the caller (job/service) around the work so
 * UsageRecorder can attribute cost without threading ids through every client.
 * Registered as a scoped binding: reset for every request and queued job.
 */
class UsageContext
{
    /** @var array{company_id: ?int, ai_analysis_id: ?int, tier: ?string} */
    private array $current = ['company_id' => null, 'ai_analysis_id' => null, 'tier' => null];

    /**
     * Runs $work with the given attribution and restores the previous one afterwards.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function within(?int $companyId, ?int $aiAnalysisId, ?string $tier, Closure $work): mixed
    {
        $previous = $this->current;
        $this->current = ['company_id' => $companyId, 'ai_analysis_id' => $aiAnalysisId, 'tier' => $tier];
        try {
            return $work();
        } finally {
            $this->current = $previous;
        }
    }

    /** @return array{company_id: ?int, ai_analysis_id: ?int, tier: ?string} */
    public function current(): array
    {
        return $this->current;
    }
}
