<?php

namespace App\Modules\SecurityAssessment\Domain\Contracts;

use App\Modules\SecurityAssessment\Domain\DTOs\DnssecStatus;

/** DNSSEC needs a validating resolver; the PHP resolver cannot tell. Optional provider. */
interface DnssecValidator
{
    public function isConfigured(): bool;

    public function check(string $domain): DnssecStatus;
}
