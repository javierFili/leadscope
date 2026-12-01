<?php

namespace App\Modules\CompanyIntelligence\Domain\DTOs;

use Carbon\CarbonInterface;

/** Read model of a current fact, consumed by scoring, AI evidence and reports. */
final class FactView
{
    /** @param array<string, mixed> $value @param array<string, mixed> $evidence */
    public function __construct(
        public readonly string $key,
        public readonly array $value,
        public readonly string $factType,
        public readonly float $confidence,
        public readonly string $sourceType,
        public readonly ?string $sourceReference,
        public readonly array $evidence,
        public readonly CarbonInterface $observedAt,
        public readonly ?string $subject,
    ) {}

    public function isAi(): bool
    {
        return $this->sourceType === 'ai';
    }
}
