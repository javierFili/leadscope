<?php

namespace App\Modules\SecurityAssessment\Domain\Contracts;

use App\Modules\SecurityAssessment\Domain\DTOs\ReputationVerdict;

/** URL/domain reputation lookup (commercial-use providers only, e.g. Google Web Risk). */
interface ReputationProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    public function check(string $url): ReputationVerdict;
}
