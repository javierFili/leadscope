<?php

namespace App\Modules\Crm\Domain\Enums;

enum LostReason: string
{
    case NoResponse = 'no_response';
    case NoBudget = 'no_budget';
    case NoNeed = 'no_need';
    case BadTiming = 'bad_timing';
    case Competitor = 'competitor';
    case NotDecisionMaker = 'not_decision_maker';
    case PriceTooHigh = 'price_too_high';
    case NotAFit = 'not_a_fit';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::NoResponse => 'No response',
            self::NoBudget => 'No budget',
            self::NoNeed => 'No need',
            self::BadTiming => 'Bad timing',
            self::Competitor => 'Chose a competitor',
            self::NotDecisionMaker => 'Could not reach the decision maker',
            self::PriceTooHigh => 'Price too high',
            self::NotAFit => 'Not a fit for our services',
            self::Other => 'Other',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
