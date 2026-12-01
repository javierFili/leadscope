<?php

namespace App\Modules\Leads\Presentation\Http\Requests;

use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        return $company ? $this->user()->can('update', $company) : $this->user()->can('create', Company::class);
    }

    public function rules(): array
    {
        $required = $this->route('company') ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:255'],
            'business_category' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'string', 'max:2048', 'regex:/^(https?:\/\/)?[a-z0-9.-]+\.[a-z]{2,}(\/.*)?$/i'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]{6,40}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'email_source' => ['required_with:email', 'nullable', 'string', 'max:255'],
            'formatted_address' => ['nullable', 'string', 'max:500'],
            'street' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'size:2'],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'force' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'website.regex' => 'Enter a valid website (e.g. https://example.it).',
            'phone.regex' => 'Enter a valid phone number.',
            'email_source.required_with' => 'Indicate where the email address was obtained (required for compliance).',
        ];
    }
}
