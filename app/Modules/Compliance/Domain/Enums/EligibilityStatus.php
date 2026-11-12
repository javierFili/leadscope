<?php

namespace App\Modules\Compliance\Domain\Enums;

/** Legal eligibility for commercial communication (independent from human approval). */
enum EligibilityStatus: string
{
    case Blocked = 'blocked';
    case ContactFound = 'contact_found';
    case ContactVerified = 'contact_verified';
    case ConsentDocumented = 'consent_documented';
    case LegalReview = 'legal_review';
    case Eligible = 'eligible';
    case Suppressed = 'suppressed';
    case OptedOut = 'opted_out';
}
