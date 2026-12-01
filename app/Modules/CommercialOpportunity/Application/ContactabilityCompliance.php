<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;

/**
 * Read-only view of the EXISTING Compliance rules for the company's e-mail,
 * shown next to the opportunity so that a high score is never mistaken for
 * permission to contact. Nothing here changes eligibility.
 */
class ContactabilityCompliance
{
    public function __construct(private readonly CommunicationEligibilityInterface $eligibility) {}

    public function status(Company $company): array
    {
        $company->loadMissing('contacts');
        $contact = $company->contacts->where('type', ContactType::Email)->sortByDesc('is_primary')->first();
        $email = $contact?->value ?? $company->email;
        if (! $email) {
            return ['email' => null, 'status' => 'blocked', 'eligible' => false, 'checks' => [], 'reasons' => [__('No e-mail address on file.')]];
        }
        $result = $this->eligibility->evaluate(new CommunicationContext(
            $email, $company->id, contactSource: $contact?->source ?? ($company->email ? 'company_file' : null),
            contactFoundAt: $contact?->created_at, contactVerifiedAt: $contact?->verified_at,
            countryCode: $company->country ?? $contact?->country_code, recipientType: $contact?->subject_type, sourceType: $contact?->origin,
        ));

        return ['email' => $email] + EligibilityResult::translate($result->toArray());
    }
}
