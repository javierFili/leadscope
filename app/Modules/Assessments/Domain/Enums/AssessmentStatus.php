<?php

namespace App\Modules\Assessments\Domain\Enums;

/** Lifecycle of one assessment execution (security, technical...). */
enum AssessmentStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case PartiallyCompleted = 'partially_completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::PartiallyCompleted, self::Failed, self::Cancelled], true);
    }

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Running;
    }

    /** Results that can be consumed by scoring, opportunities and reports. */
    public function hasResults(): bool
    {
        return $this === self::Completed || $this === self::PartiallyCompleted;
    }

    /** @return list<string> */
    public static function usable(): array
    {
        return [self::Completed->value, self::PartiallyCompleted->value];
    }
}
