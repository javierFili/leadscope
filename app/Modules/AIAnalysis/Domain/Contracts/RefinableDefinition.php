<?php

namespace App\Modules\AIAnalysis\Domain\Contracts;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

/**
 * A definition whose first result is reviewed and rewritten by a second AI pass
 * (same schema, same evidence, same post-validation). If the second pass fails,
 * the runner keeps the validated first result and adds a warning.
 */
interface RefinableDefinition extends AnalysisDefinition
{
    /** @param array<string, mixed> $context */
    public function needsRefinement(array $context): bool;

    public function refinementSystemPrompt(): string;

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $firstResult  validated result of the first pass
     */
    public function buildRefinementPrompt(EvidencePackage $evidence, array $context, array $firstResult): string;
}
