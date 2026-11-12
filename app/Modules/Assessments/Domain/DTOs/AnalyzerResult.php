<?php

namespace App\Modules\Assessments\Domain\DTOs;

use App\Modules\Assessments\Domain\Enums\AnalyzerRunStatus;

/** What one analyzer returns: its execution status, its checks and raw observations. */
final class AnalyzerResult
{
    /**
     * @param  list<FindingData>  $findings
     * @param  array<string, mixed>  $data  structured observations (kept small; no full HTML or responses)
     */
    public function __construct(
        public readonly AnalyzerRunStatus $status,
        public readonly array $findings = [],
        public readonly array $data = [],
        public readonly ?string $message = null,
    ) {}

    /** @param list<FindingData> $findings */
    public static function completed(array $findings, array $data = []): self
    {
        return new self(AnalyzerRunStatus::Completed, $findings, $data);
    }

    public static function notConfigured(string $message, array $findings = []): self
    {
        return new self(AnalyzerRunStatus::NotConfigured, $findings, [], $message);
    }

    public static function notAvailable(string $message, array $findings = [], array $data = []): self
    {
        return new self(AnalyzerRunStatus::NotAvailable, $findings, $data, $message);
    }

    public static function notApplicable(string $message): self
    {
        return new self(AnalyzerRunStatus::NotApplicable, [], [], $message);
    }

    public static function error(string $message, array $findings = [], array $data = []): self
    {
        return new self(AnalyzerRunStatus::Error, $findings, $data, $message);
    }
}
