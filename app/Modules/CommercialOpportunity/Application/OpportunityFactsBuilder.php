<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\Assessments\Application\Services\AssessmentTypeRegistry;
use App\Modules\Assessments\Domain\Contracts\AssessmentReader;
use App\Modules\CommercialOpportunity\Domain\DTOs\OpportunityFacts;
use App\Modules\CompanyIntelligence\Domain\Contracts\CompanyFactReader;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;

/** Builds the facts from the company file and the latest assessments (read contract only). */
class OpportunityFactsBuilder
{
    public function __construct(private readonly AssessmentReader $reader, private readonly AssessmentTypeRegistry $types, private readonly CompanyFactReader $facts) {}

    /**
     * Current company facts usable by signal rules (AI inferences excluded): the most reliable value per key.
     *
     * @return array<string, mixed>
     */
    private function intelligence(Company $company): array
    {
        $best = [];
        foreach ($this->facts->current($company->id, ['uses_ecommerce', 'online_booking', 'has_customer_portal']) as $f) {
            if (! $f->isAi() && $f->factType !== 'unknown' && (! isset($best[$f->key]) || $f->confidence > $best[$f->key]->confidence)) {
                $best[$f->key] = $f;
            }
        }

        return array_map(fn ($f) => isset($f->value['value']) ? (bool) $f->value['value'] : null, $best);
    }

    public function build(Company $company): OpportunityFacts
    {
        $company->loadMissing('contacts');
        $assessments = [];
        foreach (array_keys($this->types->all()) as $type) {
            $assessments[$type] = $company->website ? $this->reader->latest($company->id, $type) : null;
        }
        $technical = $assessments['technical'] ?? null;
        $emails = $company->contacts->where('type', ContactType::Email);
        $observedForm = $technical?->observation('conversion', 'contact_form');
        $social = $technical?->observation('conversion', 'social');

        return new OpportunityFacts($company->id, [
            'has_website' => (bool) $company->website,
            'category' => $company->business_category,
            'has_phone' => $company->phone_normalized !== null || $company->contacts->where('type', ContactType::Phone)->isNotEmpty(),
            'has_email' => $company->email !== null || $emails->isNotEmpty(),
            'email_verified' => $emails->whereNotNull('verified_at')->isNotEmpty(),
            'has_contact_form' => $company->contacts->where('type', ContactType::ContactForm)->isNotEmpty() || $observedForm === true ? true : ($observedForm === false ? false : null),
            'has_social' => $social === null ? null : ! empty($social),
            'has_address' => $company->formatted_address !== null,
            'business_status' => $company->business_status,
            'rating' => $company->rating,
            'ratings_count' => $company->ratings_count,
            'sector' => $company->sector_code,
            'size_band' => $company->size_band,
            'locations_count' => $company->locations_count,
        ] + $this->intelligence($company) + ['uses_ecommerce' => null, 'online_booking' => null, 'has_customer_portal' => null], $assessments);
    }
}
