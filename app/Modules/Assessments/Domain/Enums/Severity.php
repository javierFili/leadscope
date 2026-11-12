<?php

namespace App\Modules\Assessments\Domain\Enums;

enum Severity: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
    case Info = 'info';

    /** 0 = most severe (used for sorting). */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 0, self::High => 1, self::Medium => 2, self::Low => 3, self::Info => 4,
        };
    }

    /** @return list<string> most severe first */
    public static function ordered(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
