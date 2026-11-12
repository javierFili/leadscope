<?php

namespace App\Modules\AIAnalysis\Domain\Contracts;

use App\Modules\AIAnalysis\Domain\DTOs\EvidenceContribution;
use App\Modules\Leads\Domain\Models\Company;

/**
 * Extension point: other modules add verified facts (and the reference ids the
 * model may cite) to the AI evidence package without AIAnalysis depending on
 * them. Implementations are tagged "ai.evidence_contributors" in the container.
 */
interface EvidenceContributor
{
    /** Null when the module has no data for this company. */
    public function contribute(Company $company): ?EvidenceContribution;
}
