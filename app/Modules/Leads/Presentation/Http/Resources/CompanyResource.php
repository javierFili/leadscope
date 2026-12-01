<?php

namespace App\Modules\Leads\Presentation\Http\Resources;

use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'business_category' => $this->business_category,
            'description' => $this->description,
            'website' => $this->website,
            'website_domain' => $this->website_domain,
            'phone' => $this->phone,
            'email' => $this->email,
            'vat_number' => $this->vat_number,
            'vat_source' => $this->vat_source,
            'vat_source_reference' => $this->vat_source_reference,
            'vat_found_at' => $this->vat_found_at?->toIso8601String(),
            'tax_id' => $this->tax_id,
            'tax_id_type' => $this->tax_id_type,
            'tax_id_source' => $this->tax_id_source,
            'tax_id_source_reference' => $this->tax_id_source_reference,
            'sector_code' => $this->sector_code,
            'size_band' => $this->size_band,
            'size_confidence' => $this->size_confidence,
            'locations_count' => $this->locations_count,
            'lead_score' => $this->lead_score,
            'lead_category' => $this->lead_category,
            'group' => $this->group_id ? $this->group?->only(['uuid', 'name']) : null,
            'formatted_address' => $this->formatted_address,
            'street' => $this->street,
            'city' => $this->city,
            'area' => $this->area,
            'region' => $this->region,
            'postal_code' => $this->postal_code,
            'country' => $this->country,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'google_place_id' => $this->google_place_id,
            'business_status' => $this->business_status,
            'rating' => $this->rating,
            'ratings_count' => $this->ratings_count,
            'commercial_status' => $this->commercial_status?->value,
            'website_score' => $this->website_score,
            'opportunity_score' => $this->opportunity_score,
            'opportunity_level' => $this->opportunityLevel(),
            'is_favorite' => $this->isFavoriteOf($request->user()),
            'sources' => $this->whenLoaded('sources', fn () => $this->sources->pluck('provider')->unique()->values()),
            'last_enriched_at' => $this->last_enriched_at?->toIso8601String(),
            'last_analyzed_at' => $this->last_analyzed_at?->toIso8601String(),
            'last_email_sent_at' => $this->last_email_sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
