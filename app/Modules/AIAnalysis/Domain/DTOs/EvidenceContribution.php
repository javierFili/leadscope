<?php

namespace App\Modules\AIAnalysis\Domain\DTOs;

final class EvidenceContribution
{
    /**
     * @param  string  $key  facts key (e.g. "security_assessment")
     * @param  array<string, mixed>  $facts  verified, structured data only
     * @param  list<string>  $referenceIds  ids the model may cite (e.g. "security.dns_no_dmarc")
     * @param  list<string>  $unavailable  data explicitly NOT available
     * @param  array<string, mixed>  $inputReference  ids of the source records (stored with the AI analysis)
     */
    public function __construct(
        public readonly string $key,
        public readonly array $facts,
        public readonly array $referenceIds = [],
        public readonly array $unavailable = [],
        public readonly array $inputReference = [],
    ) {}
}
