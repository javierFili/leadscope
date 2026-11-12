<?php

namespace App\Modules\Assessments\Domain\DTOs;

use Carbon\CarbonInterface;

/**
 * Read model of the latest usable assessment of a company. Other modules
 * (CommercialOpportunity, Reports, AI evidence) consume this DTO instead of
 * querying the assessment tables.
 */
final class AssessmentSnapshot
{
    /**
     * @param  list<array{code: string, category: string, severity: string, confidence: float, title: string, evidence: array, analyzer: string, affected: ?string}>  $detected
     * @param  array<string, string>  $checks  code => status of every check (detected, not_detected, not_available...)
     * @param  array<string, array<string, mixed>>  $observations  analyzer key => structured observations
     * @param  array<string, string>  $analyzers  analyzer key => run status
     */
    public function __construct(
        public readonly int $id,
        public readonly string $uuid,
        public readonly string $type,
        public readonly string $status,
        public readonly ?int $score,
        public readonly float $coverage,
        public readonly float $confidence,
        public readonly ?CarbonInterface $finishedAt,
        public readonly ?CarbonInterface $expiresAt,
        public readonly array $detected,
        public readonly array $checks,
        public readonly array $observations,
        public readonly array $analyzers,
        public readonly ?string $scoringVersion = null,
    ) {}

    public function isStale(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->isPast();
    }

    public function hasDetected(string $code): bool
    {
        return ($this->checks[$code] ?? null) === 'detected';
    }

    public function checkStatus(string $code): ?string
    {
        return $this->checks[$code] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function finding(string $code): ?array
    {
        foreach ($this->detected as $f) {
            if ($f['code'] === $code) {
                return $f;
            }
        }

        return null;
    }

    public function observation(string $analyzer, string $key, mixed $default = null): mixed
    {
        return data_get($this->observations[$analyzer] ?? [], $key, $default);
    }
}
