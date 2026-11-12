<?php

namespace App\Modules\Integrations\Domain\Contracts;

use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationResult;

/**
 * Provider-agnostic LLM contract: produce JSON that validates against a schema.
 * Implemented by ClaudeClient; other providers (OpenAI, Gemini...) can be added
 * by binding another implementation.
 */
interface StructuredGeneratorInterface
{
    public function generate(StructuredGenerationRequest $request): StructuredGenerationResult;

    public function providerName(): string;

    public function isConfigured(): bool;
}
