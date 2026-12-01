<?php

namespace App\Modules\Compliance\Application;

use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use App\Modules\Leads\Application\Services\ContactClassifier;

/**
 * Finds the reviewed rule that applies to a contact (country × channel × recipient type × source)
 * and classifies recipients/sources. Unknown country or no reviewed rule → null (= blocked).
 */
class ContactabilityMatrix
{
    public function resolve(?string $country, string $channel, string $recipientType, string $sourceType): ?ContactabilityRule
    {
        if (! $country) {
            return null;
        }

        return ContactabilityRule::query()
            ->where('country_code', strtoupper($country))->where('channel', $channel)->where('status', 'reviewed')
            ->whereIn('recipient_type', [$recipientType, 'any'])->whereIn('source_type', [$sourceType, 'any'])
            ->get()
            ->sortByDesc(fn (ContactabilityRule $r) => [$r->specificity(), $r->version])
            ->first();
    }

    /** Is there any row (reviewed or not) for this country and channel? Used to explain why contact is blocked. */
    public function hasDraft(?string $country, string $channel): bool
    {
        return $country !== null && ContactabilityRule::query()->where('country_code', strtoupper($country))->where('channel', $channel)->where('status', 'draft')->exists();
    }

    /** Delegates to the shared vocabulary of Leads (single source of the lists). */
    public static function classifyEmail(?string $email): string
    {
        return ContactClassifier::emailSubjectType($email);
    }

    public static function classifySource(?string $source): string
    {
        return ContactClassifier::origin($source);
    }
}
