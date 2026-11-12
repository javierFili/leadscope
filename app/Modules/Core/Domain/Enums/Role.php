<?php

namespace App\Modules\Core\Domain\Enums;

enum Role: string
{
    case Administrator = 'administrator';
    case Analyst = 'analyst';
    case Reviewer = 'reviewer';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::Analyst => 'Analyst',
            self::Reviewer => 'Reviewer',
        };
    }
}
