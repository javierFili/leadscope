<?php

namespace App\Modules\CommercialOpportunity\Domain\DTOs;

use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;

final class DetectedSignal
{
    /** @param list<array<string, mixed>> $evidence refs to the findings/facts that triggered the signal */
    public function __construct(
        public readonly SignalDefinition $definition,
        public readonly float $confidence,
        public readonly float $relevance,
        public readonly array $evidence,
    ) {}

    public function code(): string
    {
        return $this->definition->code;
    }
}
