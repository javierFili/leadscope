<?php

namespace App\Modules\Leads\Application\Services;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\DTOs\DuplicateMatch;
use App\Modules\Leads\Domain\DTOs\SourceData;
use App\Modules\Leads\Domain\DTOs\UpsertResult;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Enums\MatchClassification;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyContact;
use App\Modules\Leads\Domain\Models\CompanyLocation;
use App\Modules\Leads\Domain\Models\CompanyNote;
use App\Modules\Leads\Domain\Models\CompanyPerson;
use App\Modules\Leads\Domain\Models\CompanyStatusHistory;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Application service for every write on the company file (expediente). */
class CompanyService
{
    /** Fields provider data may refresh even when already filled (reputation/state). */
    private const PROVIDER_REFRESHABLE = ['rating', 'ratings_count', 'business_status'];

    public function __construct(
        private readonly CompanyNormalizer $normalizer,
        private readonly DuplicateDetector $duplicates,
        private readonly ActivityLogger $activity,
        private readonly TaxIdValidator $taxIds,
    ) {}

    /**
     * Manual creation. Throws when a confirmed duplicate exists unless $force is true;
     * possible matches are allowed (the user saw the warning in the form).
     */
    public function create(CompanyData $data, bool $force = false): Company
    {
        $match = $this->duplicates->find($data);
        if (! $force && $match->classification === MatchClassification::ConfirmedMatch) {
            throw new BusinessRuleException(
                'This company already exists: :name (:reasons).',
                'duplicate_company',
                ['company_uuid' => $match->company->uuid],
                ['name' => $match->company->name, 'reasons' => implode(', ', $match->reasonTexts())],
            );
        }

        return DB::transaction(function () use ($data) {
            $company = $this->persistNew($data, SourceData::manual());
            $this->activity->log('Leads', 'company.created', 'Company “:name” created manually', 'company', $company->id, $company->id, replace: ['name' => $company->name]);

            return $company;
        });
    }

    /** Provider ingestion with duplicate rules. Ambiguous matches are never merged automatically. */
    public function upsertFromProvider(CompanyData $data, SourceData $source): UpsertResult
    {
        $match = $this->duplicates->find($data);

        return DB::transaction(function () use ($data, $source, $match) {
            return match ($match->classification) {
                MatchClassification::ConfirmedMatch => new UpsertResult(UpsertResult::UPDATED, $match, $this->mergeProviderData($match->company, $data, $source)),
                MatchClassification::PossibleMatch => new UpsertResult(UpsertResult::PENDING_REVIEW, $match),
                MatchClassification::DifferentCompany => new UpsertResult(UpsertResult::CREATED, $match, $this->persistNew($data, $source)),
            };
        });
    }

    /** Human resolution of a possible match: create as a separate company. */
    public function createFromReviewedCandidate(CompanyData $data, SourceData $source): Company
    {
        return DB::transaction(fn () => $this->persistNew($data, $source));
    }

    /** Human resolution of a possible match: the candidate is the existing company. */
    public function linkReviewedCandidate(Company $company, CompanyData $data, SourceData $source): Company
    {
        return DB::transaction(fn () => $this->mergeProviderData($company, $data, $source));
    }

    /** @param array<string, mixed> $attributes */
    public function update(Company $company, array $attributes): Company
    {
        $data = CompanyData::fromArray(array_merge($company->only(CompanyData::fields()), $attributes));
        $match = $this->duplicates->find($data, $company->id);
        if ($match->classification === MatchClassification::ConfirmedMatch) {
            throw new BusinessRuleException('These details belong to another company: :name.', 'duplicate_company', [], ['name' => $match->company->name]);
        }

        return DB::transaction(function () use ($company, $attributes) {
            $company->fill($this->derivedAttributes($attributes, $company->country));
            $dirty = array_keys($company->getDirty());
            $company->save();
            if ($dirty) {
                $this->activity->log('Leads', 'company.updated', 'Company “:name” updated', 'company', $company->id, $company->id, ['fields' => $dirty], replace: ['name' => $company->name]);
            }

            return $company;
        });
    }

    public function changeStatus(Company $company, CommercialStatus $status, ?string $reason = null): Company
    {
        if ($company->commercial_status === $status) {
            return $company;
        }

        return DB::transaction(function () use ($company, $status, $reason) {
            $from = $company->commercial_status;
            $company->update(['commercial_status' => $status]);
            CompanyStatusHistory::create([
                'company_id' => $company->id,
                'from_status' => $from?->value,
                'to_status' => $status->value,
                'reason' => $reason,
                'user_id' => Auth::id(),
            ]);
            $this->activity->log('Leads', 'company.status_changed', 'Status of “:name” changed to :status', 'company', $company->id, $company->id, ['from' => $from?->value, 'to' => $status->value], replace: ['name' => $company->name, 'status' => ['t' => $status->label()]]);

            return $company;
        });
    }

    public function archive(Company $company): void
    {
        DB::transaction(function () use ($company) {
            $company->delete();
            $this->activity->log('Leads', 'company.archived', 'Company “:name” archived', 'company', $company->id, $company->id, level: 'warning', replace: ['name' => $company->name]);
        });
    }

    public function toggleFavorite(Company $company, User $user): bool
    {
        $exists = $company->favoritedBy()->whereKey($user->id)->exists();
        $exists ? $company->favoritedBy()->detach($user->id) : $company->favoritedBy()->attach($user->id);

        return ! $exists;
    }

    public function addNote(Company $company, string $body): CompanyNote
    {
        $note = $company->notes()->create(['user_id' => Auth::id(), 'body' => $body]);
        $this->activity->log('Leads', 'company.note_added', 'Note added to “:name”', 'company', $company->id, $company->id, replace: ['name' => $company->name]);

        return $note;
    }

    /** Records a contact with its provenance. Finding a contact never implies permission to use it. */
    public function addContact(Company $company, ContactType $type, string $value, string $source, ?string $sourceReference = null, ?string $label = null, bool $primary = false, ?CompanyPerson $person = null, ?string $origin = null): CompanyContact
    {
        $normalized = match ($type) {
            ContactType::Email => strtolower(trim($value)),
            ContactType::Phone => $this->normalizer->normalizePhone($value, $company->country) ?? trim($value),
            ContactType::Website, ContactType::ContactForm => $this->normalizer->normalizeWebsite($value) ?? trim($value),
        };

        if ($company->contacts()->where('type', $type)->where('normalized_value', $normalized)->exists()) {
            throw new BusinessRuleException('This contact is already registered for the company.', 'duplicate_contact');
        }

        $origin ??= ContactClassifier::origin($source);
        $origin = in_array($origin, ContactClassifier::ORIGINS, true) ? $origin : null;

        return DB::transaction(function () use ($company, $type, $value, $normalized, $source, $sourceReference, $label, $primary, $person, $origin) {
            if ($primary) {
                $company->contacts()->where('type', $type)->update(['is_primary' => false]);
            }
            $contact = $company->contacts()->create([
                'type' => $type,
                'value' => trim($value),
                'normalized_value' => $normalized,
                'label' => $label,
                'source' => $source,
                'source_reference' => $sourceReference,
                'is_primary' => $primary || ! $company->contacts()->where('type', $type)->exists(),
                'created_by' => Auth::id(),
                // Provenance (phase 3): where it comes from, when, until when, and what kind of recipient it is.
                'company_person_id' => $person?->id,
                'origin' => $origin,
                'verification_status' => 'unverified',
                'obtained_at' => now(),
                'expires_at' => ($days = $origin ? config("contact_intelligence.retention_days.{$origin}") : null) ? now()->addDays((int) $days) : null,
                'country_code' => $company->country,
                'subject_type' => $type === ContactType::Email ? (fn ($t) => $t === 'any' ? null : $t)(ContactClassifier::emailSubjectType($normalized)) : null,
            ]);
            if ($type === ContactType::Email && $contact->is_primary) {
                $company->update(['email' => $normalized]);
            }
            $this->activity->log('Leads', 'company.contact_added', ':type contact added to “:name” (source: :source)', 'company', $company->id, $company->id, replace: ['type' => ['t' => ucfirst(str_replace('_', ' ', $type->value))], 'name' => $company->name, 'source' => $source]);

            return $contact;
        });
    }

    public function verifyContact(CompanyContact $contact, string $method = 'manual'): CompanyContact
    {
        // A contact is only "verified" with a documented method (an inferred address is never verified by default).
        if (trim($method) === '') {
            throw new BusinessRuleException('A verification method is required.', 'verification_method_required');
        }
        $contact->update(['verified_at' => now(), 'verified_by' => Auth::id(), 'verification_status' => 'verified', 'verification_method' => mb_substr($method, 0, 40)]);
        $this->activity->log('Leads', 'company.contact_verified', 'Contact :type verified', 'company', $contact->company_id, $contact->company_id, replace: ['type' => ['t' => str_replace('_', ' ', $contact->type->value)]]);

        return $contact;
    }

    public function removeContact(CompanyContact $contact): void
    {
        DB::transaction(function () use ($contact) {
            $company = $contact->company;
            $contact->delete();
            if ($contact->type === ContactType::Email && $company->email === $contact->normalized_value) {
                $next = $company->contacts()->where('type', ContactType::Email)->first();
                $next?->update(['is_primary' => true]);
                $company->update(['email' => $next?->normalized_value]);
            }
        });
    }

    /** Columns denormalized from Company Intelligence facts and the Lead Score (only for filtering and sorting). */
    public const INTELLIGENCE_COLUMNS = ['sector_code', 'size_band', 'size_confidence', 'locations_count', 'lead_score', 'lead_category'];

    /** @param array<string, mixed> $values */
    public function recordIntelligence(Company $company, array $values): void
    {
        $company->forceFill(array_intersect_key($values, array_flip(self::INTELLIGENCE_COLUMNS)))->save();
    }

    /** Called by analysis/scoring modules to keep denormalized indicators on the company. */
    public function recordScores(Company $company, ?int $websiteScore, ?int $opportunityScore): void
    {
        $company->forceFill(array_filter([
            'website_score' => $websiteScore,
            'opportunity_score' => $opportunityScore,
        ], fn ($v) => $v !== null))->save();
    }

    /**
     * Stores details published on the company's own website, only where nothing is recorded yet:
     * a VAT number never overwrites an existing one and e-mails are added only when the company has
     * no e-mail at all (e.g. Google Places does not provide one). Provenance is the page URL.
     *
     * @param  list<string>  $emails
     * @return array{vat_number: bool, emails: int}
     */
    public function recordWebsiteDetails(Company $company, ?string $vatNumber, ?string $vatUrl, array $emails, ?string $emailsUrl): array
    {
        $added = ['vat_number' => false, 'emails' => 0];
        if ($vatNumber !== null && ($company->vat_number === null || $company->vat_number === '')) {
            $company->forceFill([
                'vat_number' => $vatNumber,
                'vat_source' => 'website',
                'vat_source_reference' => $vatUrl ? mb_substr($vatUrl, 0, 500) : null,
                'vat_found_at' => now(),
            ])->save();
            $added['vat_number'] = true;
            $this->recordTaxId($company, $vatNumber, 'website', $vatUrl);
            $this->activity->log('Leads', 'company.vat_found', 'VAT number found on the website of “:name”', 'company', $company->id, $company->id, replace: ['name' => $company->name]);
        }
        if ($emails !== [] && ! $company->contacts()->where('type', ContactType::Email)->exists()) {
            foreach ($emails as $email) {
                try {
                    $this->addContact($company, ContactType::Email, $email, 'website', $emailsUrl ? mb_substr($emailsUrl, 0, 500) : null, 'Website');
                    $added['emails']++;
                } catch (BusinessRuleException) {
                    // Already registered: nothing to add.
                }
            }
        }

        return $added;
    }

    public function markAnalyzed(Company $company): void
    {
        $company->forceFill(['last_analyzed_at' => now()])->save();
    }

    private function persistNew(CompanyData $data, SourceData $source): Company
    {
        $company = Company::create($this->derivedAttributes(array_filter($data->toArray(), fn ($v) => $v !== null), $data->country) + [
            'commercial_status' => CommercialStatus::New,
            'created_by' => Auth::id(),
            'last_enriched_at' => $source->sourceType === 'provider' ? now() : null,
        ]);
        $this->attachSource($company, $data, $source);
        if ($data->email) {
            $this->addContact($company, ContactType::Email, $data->email, $source->provider);
        }

        return $company;
    }

    private function mergeProviderData(Company $company, CompanyData $data, SourceData $source): Company
    {
        // Another place of the same company (same domain/fiscal id, different Google place): a branch, not new company data.
        if ($data->googlePlaceId && $company->google_place_id && $company->google_place_id !== $data->googlePlaceId) {
            $this->recordLocation($company, $data, $source);
            $this->attachSource($company, $data, $source);

            return $company;
        }
        $incoming = $this->derivedAttributes(array_filter($data->toArray(), fn ($v) => $v !== null && $v !== ''), $data->country);
        foreach ($incoming as $field => $value) {
            $isEmpty = $company->{$field} === null || $company->{$field} === '';
            if ($isEmpty || in_array($field, self::PROVIDER_REFRESHABLE, true)) {
                $company->{$field} = $value;
            }
        }
        if ($source->sourceType === 'provider') {
            $company->last_enriched_at = now();
        }
        $company->save();
        $this->attachSource($company, $data, $source);

        return $company;
    }

    /** Branch from a provider place. Provider coordinates/content expire with the source (≤ 30 days for Places). */
    public function recordLocation(Company $company, CompanyData $data, SourceData $source): CompanyLocation
    {
        $location = CompanyLocation::updateOrCreate(
            ['google_place_id' => $data->googlePlaceId],
            [
                'company_id' => $company->id, 'label' => mb_substr($data->name, 0, 200), 'formatted_address' => $data->formattedAddress ? mb_substr($data->formattedAddress, 0, 500) : null,
                'city' => $data->city, 'region' => $data->region, 'country' => $data->country ? strtoupper($data->country) : $company->country,
                'latitude' => $data->latitude, 'longitude' => $data->longitude, 'phone' => $data->phone ? mb_substr($data->phone, 0, 40) : null,
                'source' => $source->provider, 'source_reference' => $source->externalId, 'fetched_at' => now(), 'expires_at' => $source->expiresAt,
            ],
        );
        $this->refreshLocationsCount($company);
        if ($location->wasRecentlyCreated) {
            $this->activity->log('Leads', 'company.location_added', 'Branch added to “:name” (:city)', 'company', $company->id, $company->id, replace: ['name' => $company->name, 'city' => $data->city ?? '—']);
        }

        return $location;
    }

    /** locations_count = the main place + its branches. */
    public function refreshLocationsCount(Company $company): void
    {
        $company->forceFill(['locations_count' => 1 + $company->locations()->count()])->save();
    }

    /** Fiscal id published by the company itself (website) or entered by a person. Never overwrites an existing one. */
    public function recordTaxId(Company $company, string $raw, string $source, ?string $reference = null): bool
    {
        $tax = $this->taxIds->normalize($company->country, $raw);
        if ($tax === null || ($company->tax_id !== null && $company->tax_id !== '')) {
            return false;
        }
        $company->forceFill(['tax_id' => $tax['value'], 'tax_id_type' => $tax['type'], 'tax_id_source' => $source, 'tax_id_source_reference' => $reference ? mb_substr($reference, 0, 500) : null])->save();
        $this->activity->log('Leads', 'company.tax_id_found', ':type found for “:name”', 'company', $company->id, $company->id, replace: ['type' => $tax['type'], 'name' => $company->name]);

        return true;
    }

    private function attachSource(Company $company, CompanyData $data, SourceData $source): void
    {
        $company->sources()->updateOrCreate(
            ['provider' => $source->provider, 'external_id' => $source->externalId],
            [
                'source_type' => $source->sourceType,
                'fields_provided' => $data->providedFields(),
                'payload' => $source->payload,
                'attribution' => $source->attribution,
                'discovery_run_id' => $source->discoveryRunId,
                'created_by' => Auth::id(),
                'fetched_at' => now(),
                'expires_at' => $source->expiresAt,
                'purged_at' => null,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function derivedAttributes(array $attributes, ?string $country): array
    {
        if (array_key_exists('name', $attributes)) {
            $attributes['normalized_name'] = $this->normalizer->normalizeName($attributes['name']);
        }
        if (array_key_exists('website', $attributes)) {
            $attributes['website'] = $this->normalizer->normalizeWebsite($attributes['website']);
            $attributes['website_domain'] = $this->normalizer->extractDomain($attributes['website']);
        }
        if (array_key_exists('phone', $attributes)) {
            $attributes['phone_normalized'] = $this->normalizer->normalizePhone($attributes['phone'], $attributes['country'] ?? $country);
        }
        if (isset($attributes['country'])) {
            $attributes['country'] = strtoupper($attributes['country']);
        }
        if (array_key_exists('tax_id', $attributes)) {
            $tax = $this->taxIds->normalize($attributes['country'] ?? $country, $attributes['tax_id']);
            $attributes['tax_id'] = $tax['value'] ?? null;
            $attributes['tax_id_type'] = $tax['type'] ?? null;
            if ($tax === null) {
                unset($attributes['tax_id'], $attributes['tax_id_type']);
            }
        }
        unset($attributes['email']); // emails are managed as contacts with provenance

        return $attributes;
    }

    public function previewDuplicate(CompanyData $data, ?int $ignoreId = null): DuplicateMatch
    {
        return $this->duplicates->find($data, $ignoreId);
    }
}
