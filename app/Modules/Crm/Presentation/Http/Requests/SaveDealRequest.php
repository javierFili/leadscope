<?php

namespace App\Modules\Crm\Presentation\Http\Requests;

use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Settings\Application\SettingsDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('crm.manage');
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'company' => [$creating ? 'required' : 'prohibited', 'uuid'],
            'stage' => [$creating ? 'nullable' : 'prohibited', Rule::in(array_map(fn ($s) => $s->value, DealStage::open()))],
            'title' => [$creating ? 'nullable' : 'sometimes', 'string', 'max:200'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'service_codes' => ['nullable', 'array', 'max:9'],
            'service_codes.*' => ['string', 'max:60'],
            'estimated_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'currency' => ['nullable', Rule::in(SettingsDefinition::CURRENCIES)],
            'probability' => ['nullable', 'integer', 'between:0,100'],
            'expected_close_date' => ['nullable', 'date'],
            'source' => ['nullable', 'string', 'max:40'],
        ];
    }
}
