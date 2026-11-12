<?php

namespace App\Modules\Compliance\Domain\Contracts;

use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;

interface CommunicationEligibilityInterface
{
    public function evaluate(CommunicationContext $context): EligibilityResult;
}
