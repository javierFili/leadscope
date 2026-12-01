<?php

namespace App\Modules\Compliance\Presentation\Http\Requests;

use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST: key + content) or change (PUT: content only; key fields are ignored, the key of a rule never changes). */
class SaveContactabilityRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('compliance.rules.manage');
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'country_code' => [Rule::requiredIf($creating), 'string', 'size:2', 'alpha'],
            'channel' => [Rule::requiredIf($creating), Rule::in(ContactabilityRule::CHANNELS)],
            'recipient_type' => [Rule::requiredIf($creating), Rule::in(ContactabilityRule::RECIPIENT_TYPES)],
            'source_type' => [Rule::requiredIf($creating), Rule::in(ContactabilityRule::SOURCE_TYPES)],
            'rule' => ['required', Rule::in(ContactabilityRule::RULES)],
            'requirements' => ['nullable', 'array'],
            'requirements.*' => ['nullable'],
            'platform_restrictions' => ['nullable', 'string', 'max:2000'],
            'retention_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'legal_reference' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
