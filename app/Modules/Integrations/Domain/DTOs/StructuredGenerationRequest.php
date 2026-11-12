<?php

namespace App\Modules\Integrations\Domain\DTOs;

final class StructuredGenerationRequest
{
    /** @param array<string, mixed> $schema JSON Schema (may include constraints validated locally) */
    public function __construct(
        public readonly string $system,
        public readonly string $prompt,
        public readonly array $schema,
        public readonly string $operation = 'structured_generation',
        public readonly ?string $model = null,
        public readonly ?int $maxTokens = null,
        public readonly ?string $effort = null,
    ) {}
}
