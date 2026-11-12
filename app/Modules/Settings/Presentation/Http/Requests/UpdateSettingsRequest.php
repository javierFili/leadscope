<?php

namespace App\Modules\Settings\Presentation\Http\Requests;

use App\Modules\Outreach\Application\EmailHtmlSanitizer;
use App\Modules\Settings\Application\SettingsDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('settings.manage');
    }

    public function rules(): array
    {
        $definition = SettingsDefinition::all()[$this->route('group')] ?? abort(404);

        return collect($definition)->map(fn ($meta) => array_merge(['sometimes'], $meta['rules']))->all();
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($this->route('group') === 'email' && isset($data['signature_html'])) {
            $data['signature_html'] = app(EmailHtmlSanitizer::class)->clean($data['signature_html']);
        }

        return $data;
    }
}
