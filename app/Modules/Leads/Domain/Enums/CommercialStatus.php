<?php

namespace App\Modules\Leads\Domain\Enums;

/** Commercial pipeline state — unrelated to technical analysis status. */
enum CommercialStatus: string
{
    case New = 'new';
    case Interesting = 'interesting';
    case InReview = 'in_review';
    case Contacted = 'contacted';
    case FollowUp = 'follow_up';
    case Converted = 'converted';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Interesting => 'Interesting',
            self::InReview => 'In Review',
            self::Contacted => 'Contacted',
            self::FollowUp => 'Follow Up',
            self::Converted => 'Converted',
            self::Discarded => 'Discarded',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
