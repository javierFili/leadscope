<?php

namespace App\Modules\Leads\Presentation\Http\Requests;

use App\Modules\Leads\Application\Services\CompanyQuery;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Company::class);
    }

    public function rules(): array
    {
        return [
            'preset' => ['nullable', Rule::in(CompanyQuery::PRESETS)],
            'search' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:2'],
            'city' => ['nullable', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'business_category' => ['nullable', 'string', 'max:60'],
            'commercial_status' => ['nullable', Rule::enum(CommercialStatus::class)],
            'opportunity' => ['nullable', Rule::in(['high', 'medium', 'low', 'pending'])],
            'contact' => ['nullable', Rule::in(['email', 'phone', 'none'])],
            'has_website' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'source' => ['nullable', 'string', 'max:40'],
            'sector' => ['nullable', 'string', 'max:60'],
            'size_band' => ['nullable', Rule::in(array_keys((array) config('intelligence.size_bands')))],
            'min_locations' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'lead_score_min' => ['nullable', 'integer', 'between:0,100'],
            'lead_score_max' => ['nullable', 'integer', 'between:0,100'],
            'lead_category' => ['nullable', Rule::in(['strategic', 'high', 'medium', 'low', 'insufficient_data'])],
            'technology' => ['nullable', 'string', 'max:120'],
            'signal' => ['nullable', 'string', 'max:60'],
            'service' => ['nullable', 'string', 'max:60'],
            'email_type' => ['nullable', Rule::in(['any', 'verified', 'published', 'provider'])],
            'has_people' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(array_keys(CompanyQuery::SORTABLE))],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
