<?php

namespace App\Modules\Outreach\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('draft'));
    }

    public function rules(): array
    {
        return [
            'to_email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'company_contact_id' => ['sometimes', 'nullable', 'integer'],
            'cc' => ['sometimes', 'array', 'max:'.config('outreach.max_cc')],
            'cc.*' => ['email:rfc', 'max:255'],
            'bcc' => ['sometimes', 'array', 'max:'.config('outreach.max_bcc')],
            'bcc.*' => ['email:rfc', 'max:255'],
            'subject' => ['sometimes', 'string', 'max:255'],
            'body_html' => ['sometimes', 'string', 'max:100000'],
        ];
    }
}
