<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\DTOs\AssessmentTypeDefinition;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;

/** Assessment types registered by modules at boot (SecurityAssessment, TechnicalAssessment...). */
class AssessmentTypeRegistry
{
    /** @var array<string, AssessmentTypeDefinition> */
    private array $types = [];

    public function register(AssessmentTypeDefinition $definition): void
    {
        $this->types[$definition->type] = $definition;
    }

    public function get(string $type): AssessmentTypeDefinition
    {
        return $this->types[$type] ?? throw new BusinessRuleException('Unknown assessment type.', 'unknown_assessment_type');
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    /** @return array<string, AssessmentTypeDefinition> */
    public function all(): array
    {
        return $this->types;
    }
}
