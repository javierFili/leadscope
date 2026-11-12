<?php

namespace App\Modules\Assessments\Domain\Contracts;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;

/**
 * One independent, passive check family. Adding an analyzer = implement this
 * interface and list the class in the module config (see docs/architecture-extensions.md).
 * Analyzers must never throw for expected conditions (unreachable host, missing
 * record, provider not configured): they return the matching AnalyzerResult.
 */
interface AnalyzerInterface
{
    /** Stable identifier stored with every run and finding (e.g. "tls", "dns_email"). */
    public function key(): string;

    /** Score category the analyzer contributes to. */
    public function category(): string;

    /** Bump when detection logic changes (stored for historical comparison). */
    public function version(): string;

    public function analyze(AnalysisContext $context): AnalyzerResult;
}
