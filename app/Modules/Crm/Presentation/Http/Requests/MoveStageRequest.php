<?php

namespace App\Modules\Crm\Presentation\Http\Requests;

use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Enums\LostReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('crm.manage');
    }

    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::enum(DealStage::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'lost_reason' => ['required_if:stage,lost', 'nullable', Rule::enum(LostReason::class)],
            'lost_notes' => ['nullable', 'string', 'max:2000'],
            'won_amount' => ['required_if:stage,won', 'nullable', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }
}
