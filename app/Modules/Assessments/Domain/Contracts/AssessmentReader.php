<?php

namespace App\Modules\Assessments\Domain\Contracts;

use App\Modules\Assessments\Domain\DTOs\AssessmentSnapshot;

/** Read-side contract consumed by other modules (no direct table access). */
interface AssessmentReader
{
    /** Latest completed or partially completed assessment of a type, or null. */
    public function latest(int $companyId, string $type): ?AssessmentSnapshot;
}
