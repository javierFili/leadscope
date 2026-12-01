<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Outreach\Domain\Models\EmailDraft;

/** Bridges a draft to the Compliance module (contact provenance → CommunicationContext). */
class EmailEligibilityService
{
    public function __construct(private readonly CommunicationEligibilityInterface $eligibility) {}

    public function evaluate(EmailDraft $draft): EligibilityResult
    {
        $contact = $draft->to_email
            ? $draft->company->contacts()->where('type', ContactType::Email)->where('normalized_value', $draft->to_email)->first()
            : null;

        $result = $this->eligibility->evaluate(new CommunicationContext(
            email: $draft->to_email,
            companyId: $draft->company_id,
            contactSource: $contact ? trim($contact->source.($contact->source_reference ? ' — '.$contact->source_reference : '')) : null,
            contactFoundAt: $contact?->created_at,
            contactVerifiedAt: $contact?->verified_at,
            // Type and origin of the recipient when recorded (phase 3); otherwise derived from the address and the source.
            countryCode: $draft->company->country ?? $contact?->country_code,
            recipientType: $contact?->subject_type,
            sourceType: $contact?->origin,
        ));

        // CC/BCC recipients must be eligible too (same company → same country).
        foreach (array_merge($draft->cc ?? [], $draft->bcc ?? []) as $extra) {
            $r = $this->eligibility->evaluate(new CommunicationContext($extra, $draft->company_id, contactSource: 'manual (cc/bcc)', countryCode: $draft->company->country));
            if (! $r->eligible()) {
                return new EligibilityResult($r->status, $result->checks, array_merge($result->reasons, ["Additional recipient {$extra} is not eligible."]));
            }
        }

        $draft->forceFill(['last_eligibility' => $result->toArray(), 'eligibility_checked_at' => now()])->save();

        return $result;
    }
}
