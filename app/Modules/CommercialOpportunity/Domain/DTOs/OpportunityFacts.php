<?php

namespace App\Modules\CommercialOpportunity\Domain\DTOs;

use App\Modules\Assessments\Domain\DTOs\AssessmentSnapshot;

/**
 * Everything the opportunity rules may read, obtained through read contracts
 * (no direct access to assessment tables). Null facts mean "unknown".
 */
final class OpportunityFacts
{
    /**
     * @param  array<string, mixed>  $company  company.* facts (has_website, category, has_phone...)
     * @param  array<string, AssessmentSnapshot|null>  $assessments  type => latest usable snapshot
     */
    public function __construct(
        public readonly int $companyId,
        public readonly array $company,
        public readonly array $assessments,
    ) {}

    public function fact(string $path): mixed
    {
        return data_get(['company' => $this->company], $path);
    }

    public function assessment(string $type): ?AssessmentSnapshot
    {
        return $this->assessments[$type] ?? null;
    }

    public function category(): ?string
    {
        return $this->company['category'] ?? null;
    }

    /** Stable fingerprint of the inputs (used to avoid duplicate analyses). */
    public function fingerprint(): array
    {
        return [
            'company' => $this->company,
            'assessments' => array_map(fn ($s) => $s ? ['id' => $s->id, 'finished_at' => $s->finishedAt?->toIso8601String(), 'stale' => $s->isStale()] : null, $this->assessments),
        ];
    }
}
