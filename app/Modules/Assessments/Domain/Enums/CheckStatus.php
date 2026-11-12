<?php

namespace App\Modules\Assessments\Domain\Enums;

/**
 * Outcome of one check. Only `detected` means "the problem was observed".
 * `not_detected` is NOT a security guarantee, and `not_available` / `error` /
 * `not_configured` are never turned into a problem.
 */
enum CheckStatus: string
{
    case Detected = 'detected';
    case NotDetected = 'not_detected';
    case NotApplicable = 'not_applicable';
    case NotAvailable = 'not_available';
    case Error = 'error';
    case NotConfigured = 'not_configured';

    /** The check produced a conclusion based on evidence (positive or negative). */
    public function isEvaluated(): bool
    {
        return $this === self::Detected || $this === self::NotDetected;
    }
}
