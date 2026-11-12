<?php

namespace App\Modules\AIAnalysis\Domain\Contracts;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

/** One versioned AI task: prompt + JSON schema + semantic post-validation. */
interface AnalysisDefinition
{
    public function type(): string;

    /** Bump when the prompt text changes. */
    public function version(): string;

    /** Bump when the schema changes. */
    public function schemaVersion(): string;

    public function systemPrompt(): string;

    /** Template with {{placeholders}}; stored with the prompt version. */
    public function userTemplate(): string;

    /** @return array<string, mixed> */
    public function schema(): array;

    /** @param array<string, mixed> $context */
    public function buildUserPrompt(EvidencePackage $evidence, array $context): string;

    /**
     * Semantic checks beyond the schema (references must exist in the evidence...).
     *
     * @param  array<string, mixed>  $result
     * @return array{result: array<string, mixed>, discarded: list<array<string, mixed>>, errors: list<string>}
     */
    public function postValidate(array $result, EvidencePackage $evidence, array $context): array;
}
