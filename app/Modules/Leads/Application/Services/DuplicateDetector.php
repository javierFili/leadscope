<?php

namespace App\Modules\Leads\Application\Services;

use App\Modules\Core\Support\Translatable;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\DTOs\DuplicateMatch;
use App\Modules\Leads\Domain\Enums\MatchClassification;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyLocation;
use Illuminate\Support\Collection;

/**
 * Classifies a candidate against existing companies.
 *
 *  - ConfirmedMatch: same Google Place ID (of the company or one of its branches), same fiscal id, or strong combination of signals.
 *  - PossibleMatch : some signals match; a human must decide (never auto-merged).
 *  - DifferentCompany
 */
class DuplicateDetector
{
    private const PROXIMITY_DEGREES = 0.0025; // ~250 m search box

    public function __construct(private readonly CompanyNormalizer $normalizer, private readonly TaxIdValidator $taxIds) {}

    public function find(CompanyData $candidate, ?int $ignoreCompanyId = null): DuplicateMatch
    {
        if ($candidate->googlePlaceId) {
            $byPlace = Company::query()->where('google_place_id', $candidate->googlePlaceId)
                ->when($ignoreCompanyId, fn ($q) => $q->whereKeyNot($ignoreCompanyId))->first();
            if ($byPlace) {
                return new DuplicateMatch(MatchClassification::ConfirmedMatch, $byPlace, 100, [Translatable::make('Same Google Place ID')]);
            }
            // A known branch of a company (company_locations) is the same company.
            $byLocation = Company::query()->whereIn('id', CompanyLocation::query()->where('google_place_id', $candidate->googlePlaceId)->select('company_id'))
                ->when($ignoreCompanyId, fn ($q) => $q->whereKeyNot($ignoreCompanyId))->first();
            if ($byLocation) {
                return new DuplicateMatch(MatchClassification::ConfirmedMatch, $byLocation, 100, [Translatable::make('Same Google Place ID (branch)')]);
            }
        }

        if ($candidate->taxId && $candidate->country) {
            $tax = $this->taxIds->normalize($candidate->country, $candidate->taxId);
            $byTax = $tax ? Company::query()->where('country', strtoupper($candidate->country))->where('tax_id', $tax['value'])
                ->when($ignoreCompanyId, fn ($q) => $q->whereKeyNot($ignoreCompanyId))->first() : null;
            if ($byTax) {
                return new DuplicateMatch(MatchClassification::ConfirmedMatch, $byTax, 100, [Translatable::make('Same fiscal id (:type :value)', ['type' => $tax['type'], 'value' => $tax['value']])]);
            }
        }

        $best = DuplicateMatch::none();
        foreach ($this->candidates($candidate, $ignoreCompanyId) as $company) {
            $match = $this->compare($candidate, $company);
            if ($match->score > $best->score) {
                $best = $match;
            }
        }

        return $best;
    }

    public function compare(CompanyData $candidate, Company $company): DuplicateMatch
    {
        $reasons = [];
        $score = 0;

        $domain = $this->normalizer->extractDomain($candidate->website);
        $domainMatch = $domain && ! $this->normalizer->isSharedDomain($domain) && $domain === $company->website_domain;
        if ($domainMatch) {
            $score += 45;
            $reasons[] = Translatable::make('Same website domain (:domain)', ['domain' => $domain]);
        }

        $phone = $this->normalizer->normalizePhone($candidate->phone, $candidate->country ?? $company->country);
        $phoneMatch = $phone && $phone === $company->phone_normalized;
        if ($phoneMatch) {
            $score += 40;
            $reasons[] = Translatable::make('Same phone number');
        }

        $similarity = $this->normalizer->nameSimilarity($this->normalizer->normalizeName($candidate->name), (string) $company->normalized_name);
        if ($similarity >= 90) {
            $score += 30;
            $reasons[] = Translatable::make('Same or nearly identical name');
        } elseif ($similarity >= 70) {
            $score += 15;
            $reasons[] = Translatable::make('Similar name (:percent%)', ['percent' => $similarity]);
        }

        $distance = $this->normalizer->distanceMeters($candidate->latitude, $candidate->longitude, $company->latitude, $company->longitude);
        if ($distance !== null && $distance <= 50) {
            $score += 20;
            $reasons[] = Translatable::make('Within :meters m', ['meters' => round($distance)]);
        } elseif ($distance !== null && $distance <= 150) {
            $score += 10;
            $reasons[] = Translatable::make('Within :meters m', ['meters' => round($distance)]);
        }

        $addressA = $this->normalizer->normalizeAddress($candidate->formattedAddress);
        if ($addressA !== '' && $addressA === $this->normalizer->normalizeAddress($company->formatted_address)) {
            $score += 15;
            $reasons[] = Translatable::make('Same address');
        }

        $nearby = $distance !== null && $distance <= 150;
        $confirmed = ($domainMatch && ($phoneMatch || $similarity >= 70 || $nearby))
            || ($phoneMatch && $similarity >= 70)
            || ($similarity >= 90 && $distance !== null && $distance <= 50);

        $classification = match (true) {
            $confirmed => MatchClassification::ConfirmedMatch,
            $score >= 35 => MatchClassification::PossibleMatch,
            default => MatchClassification::DifferentCompany,
        };

        return new DuplicateMatch($classification, $classification === MatchClassification::DifferentCompany ? null : $company, min(100, $score), $reasons);
    }

    /** @return Collection<int, Company> */
    private function candidates(CompanyData $candidate, ?int $ignoreCompanyId): Collection
    {
        $domain = $this->normalizer->extractDomain($candidate->website);
        $phone = $this->normalizer->normalizePhone($candidate->phone, $candidate->country);
        $name = $this->normalizer->normalizeName($candidate->name);
        $firstToken = strtok($name, ' ') ?: $name;

        return Company::query()
            ->when($ignoreCompanyId, fn ($q) => $q->whereKeyNot($ignoreCompanyId))
            ->where(function ($q) use ($domain, $phone, $name, $firstToken, $candidate) {
                $q->whereRaw('1 = 0');
                if ($domain && ! $this->normalizer->isSharedDomain($domain)) {
                    $q->orWhere('website_domain', $domain);
                }
                if ($phone) {
                    $q->orWhere('phone_normalized', $phone);
                }
                if ($name !== '') {
                    $q->orWhere('normalized_name', $name);
                    if (strlen($firstToken) >= 3 && $candidate->city) {
                        $q->orWhere(fn ($q) => $q->where('city', $candidate->city)->where('normalized_name', 'like', $firstToken.'%'));
                    }
                }
                if ($candidate->latitude !== null && $candidate->longitude !== null) {
                    $q->orWhere(fn ($q) => $q
                        ->whereBetween('latitude', [$candidate->latitude - self::PROXIMITY_DEGREES, $candidate->latitude + self::PROXIMITY_DEGREES])
                        ->whereBetween('longitude', [$candidate->longitude - self::PROXIMITY_DEGREES, $candidate->longitude + self::PROXIMITY_DEGREES]));
                }
            })
            ->limit(50)
            ->get();
    }
}
