<?php

namespace App\Modules\Assessments\Domain\Enums;

/** Execution status of one analyzer inside an assessment. */
enum AnalyzerRunStatus: string
{
    case Completed = 'completed';
    case Error = 'error';
    case NotConfigured = 'not_configured';
    case NotAvailable = 'not_available';
    case NotApplicable = 'not_applicable';
    case Skipped = 'skipped';

    /** The analyzer produced evidence the score can use. */
    public function evaluated(): bool
    {
        return $this === self::Completed;
    }
}
