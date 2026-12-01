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
        // Analysis tier (basic|standard|deep, config/llm.php); resolved by LlmGateway into model/effort/max tokens.
        public readonly ?string $tier = null,
        // Reasoning on/off for providers that allow it (DeepSeek). Null = provider default.
        public readonly ?bool $thinking = null,
    ) {}

    /** @param array<string, mixed> $overrides */
    public function with(array $overrides): self
    {
        return new self(...array_merge(get_object_vars($this), $overrides));
    }
}
