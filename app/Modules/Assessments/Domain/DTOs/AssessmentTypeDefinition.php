<?php

namespace App\Modules\Assessments\Domain\DTOs;

/** An assessment type contributed by a module (security, technical...). */
final class AssessmentTypeDefinition
{
    /**
     * @param  list<class-string>  $analyzers  classes implementing AnalyzerInterface, run in order
     * @param  array<string, string>  $categories  category key => English label
     */
    public function __construct(
        public readonly string $type,
        public readonly string $label,
        public readonly string $module,
        public readonly array $analyzers,
        public readonly array $categories,
        public readonly string $scoreProfile,
        public readonly int $validityDays = 30,
        public readonly bool $requiresWebsite = true,
    ) {}
}
