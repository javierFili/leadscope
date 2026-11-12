<?php

namespace App\Modules\Integrations\Domain\DTOs;

final class StructuredGenerationResult
{
    /** @param array<string, mixed> $data validated JSON */
    public function __construct(
        public readonly array $data,
        public readonly string $model,
        public readonly ?int $inputTokens,
        public readonly ?int $outputTokens,
        public readonly string $stopReason,
        public readonly int $durationMs,
        public readonly ?string $requestId = null,
        public readonly bool $servedByFallback = false,
    ) {}
}
