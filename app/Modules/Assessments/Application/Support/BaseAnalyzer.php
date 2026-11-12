<?php

namespace App\Modules\Assessments\Application\Support;

use App\Modules\Assessments\Domain\Contracts\AnalyzerInterface;
use App\Modules\Assessments\Domain\DTOs\FindingData;
use App\Modules\Assessments\Domain\Enums\Severity;

/** Small helper base: identity constants + finding builders bound to the analyzer category. */
abstract class BaseAnalyzer implements AnalyzerInterface
{
    protected const KEY = '';

    protected const CATEGORY = '';

    protected const VERSION = '1.0';

    public function key(): string
    {
        return static::KEY;
    }

    public function category(): string
    {
        return static::CATEGORY;
    }

    public function version(): string
    {
        return static::VERSION;
    }

    protected function issue(string $code, Severity $severity, string $title, string $description, string $recommendation, array $evidence = [], float $confidence = 1.0, ?string $affected = null, ?string $reference = null, array $params = []): FindingData
    {
        return FindingData::detected($code, static::CATEGORY, $severity, $title, $description, $recommendation, $evidence, $confidence, $affected, $reference, $params);
    }

    protected function ok(string $code, string $title, array $evidence = [], float $confidence = 1.0, ?string $affected = null, array $params = []): FindingData
    {
        return FindingData::notDetected($code, static::CATEGORY, $title, $evidence, $confidence, $affected, $params);
    }

    protected function unavailable(string $code, string $title, string $reason, array $evidence = [], array $params = []): FindingData
    {
        return FindingData::unavailable($code, static::CATEGORY, $title, $reason, $evidence, $params);
    }

    protected function notApplicable(string $code, string $title, string $reason, array $params = []): FindingData
    {
        return FindingData::notApplicable($code, static::CATEGORY, $title, $reason, $params);
    }
}
