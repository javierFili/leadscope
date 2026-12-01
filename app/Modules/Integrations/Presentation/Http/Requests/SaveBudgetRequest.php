<?php

namespace App\Modules\Integrations\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('costs.manage');
    }

    /** Scopes: "global" or a provider key declared in config/integrations.php. */
    public static function scopes(): array
    {
        return array_merge(['global'], array_keys((array) config('integrations.providers')));
    }

    public function rules(): array
    {
        return [
            'monthly_limit_usd' => ['required', 'numeric', 'min:0', 'max:100000'],
            'alert_threshold_pct' => ['required', 'integer', 'min:1', 'max:100'],
            'active' => ['required', 'boolean'],
        ];
    }
}
