<?php

namespace App\Modules\Assessments\Domain\DTOs;

use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Enums\Severity;

/**
 * Normalized result of one check. Texts are English templates (translation
 * keys) whose :placeholders are filled from `params` when displayed, so the
 * same finding is rendered in Spanish, Italian or English.
 */
final class FindingData
{
    /**
     * @param  array<string, mixed>  $evidence  measured/observed values only (kept small)
     * @param  array<string, scalar|array{t: string}|null>  $params  values may be translatable {t: key}
     */
    public function __construct(
        public readonly string $code,
        public readonly string $category,
        public readonly CheckStatus $status,
        public readonly Severity $severity,
        public readonly string $title,
        public readonly string $description = '',
        public readonly string $recommendation = '',
        public readonly array $evidence = [],
        public readonly float $confidence = 1.0,
        public readonly ?string $affected = null,
        public readonly ?string $reference = null,
        public readonly array $params = [],
    ) {}

    /** A problem observed with evidence. */
    public static function detected(string $code, string $category, Severity $severity, string $title, string $description, string $recommendation, array $evidence = [], float $confidence = 1.0, ?string $affected = null, ?string $reference = null, array $params = []): self
    {
        return new self($code, $category, CheckStatus::Detected, $severity, $title, $description, $recommendation, $evidence, $confidence, $affected, $reference, $params);
    }

    /** The check ran and did not observe the problem (not a guarantee). */
    public static function notDetected(string $code, string $category, string $title, array $evidence = [], float $confidence = 1.0, ?string $affected = null, array $params = []): self
    {
        return new self($code, $category, CheckStatus::NotDetected, Severity::Info, $title, '', '', $evidence, $confidence, $affected, null, $params);
    }

    /** The data needed by the check could not be obtained or is inconclusive. */
    public static function unavailable(string $code, string $category, string $title, string $reason, array $evidence = [], array $params = []): self
    {
        return new self($code, $category, CheckStatus::NotAvailable, Severity::Info, $title, $reason, '', $evidence, 0.0, null, null, $params);
    }

    public static function notApplicable(string $code, string $category, string $title, string $reason, array $params = []): self
    {
        return new self($code, $category, CheckStatus::NotApplicable, Severity::Info, $title, $reason, '', [], 0.0, null, null, $params);
    }

    public function withStatus(CheckStatus $status): self
    {
        return new self($this->code, $this->category, $status, $this->severity, $this->title, $this->description, $this->recommendation, $this->evidence, $this->confidence, $this->affected, $this->reference, $this->params);
    }
}
