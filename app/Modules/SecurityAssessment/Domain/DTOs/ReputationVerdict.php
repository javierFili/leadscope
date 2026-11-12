<?php

namespace App\Modules\SecurityAssessment\Domain\DTOs;

final class ReputationVerdict
{
    /** @param list<string> $threats threat types reported by the provider */
    public function __construct(public readonly bool $listed, public readonly array $threats, public readonly string $provider) {}
}
