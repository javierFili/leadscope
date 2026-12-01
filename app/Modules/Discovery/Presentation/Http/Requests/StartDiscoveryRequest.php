<?php

namespace App\Modules\Discovery\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StartDiscoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('discovery.run');
    }

    public function rules(): array
    {
        return [
            'provider' => ['nullable', Rule::in(array_keys(config('discovery.providers')))],
            'country' => ['required', 'string', 'size:2', Rule::in(array_keys(config('discovery.countries')))],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'query' => ['nullable', 'string', 'max:120', 'required_without_all:category,sector'],
            'sector' => ['nullable', 'string', 'max:60', Rule::exists('sectors', 'code')->where('active', true)],
            'region' => ['nullable', 'string', 'max:120'],
            'mode' => ['nullable', Rule::in(['text', 'nearby'])],
            'radius_meters' => ['nullable', 'integer', 'min:100', 'max:'.config('discovery.max_radius_meters'), 'required_if:mode,nearby'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_if:mode,nearby', 'required_if:category,all', 'required_with:radius_meters'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'max_results' => ['required', 'integer', 'min:1', 'max:'.config('discovery.max_results_limit')],
            // Optional: derived from the country when missing (DiscoveryCriteria::languageFor).
            'language' => ['nullable', Rule::in(array_keys(config('discovery.languages')))],
            'filters' => ['nullable', 'array'],
            'filters.min_rating' => ['nullable', 'numeric', 'between:0,5'],
            'filters.only_with_website' => ['nullable', 'boolean'],
            'filters.exclude_closed' => ['nullable', 'boolean'],
            'filters.website' => ['nullable', Rule::in(['any', 'with', 'without'])],
        ];
    }

    public function messages(): array
    {
        return [
            'query.required_without_all' => __('Provide a search query or choose a business category or sector.'),
            'latitude.required_if' => __('Choose a point on the map to search all types of business.'),
        ];
    }
}
