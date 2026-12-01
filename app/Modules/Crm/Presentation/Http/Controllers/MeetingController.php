<?php

namespace App\Modules\Crm\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Crm\Application\MeetingService;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\Meeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeetingController extends Controller
{
    public function __construct(private readonly MeetingService $meetings) {}

    private function rules(bool $creating): array
    {
        return [
            'scheduled_at' => [$creating ? 'required' : 'sometimes', 'date'], 'duration_min' => ['nullable', 'integer', 'between:5,600'],
            'channel' => ['nullable', 'in:in_person,video,phone'], 'location' => ['nullable', 'string', 'max:500'],
            'attendees' => ['nullable', 'array', 'max:20'], 'attendees.*' => ['string', 'max:160'],
            'agenda' => ['nullable', 'string', 'max:5000'], 'notes' => ['nullable', 'string', 'max:10000'],
            'outcome' => ['nullable', 'in:held,no_show,rescheduled,cancelled'],
        ];
    }

    public function store(Request $request, Deal $deal): JsonResponse
    {
        $this->authorize('update', $deal);

        return ApiResponse::success($this->meetings->schedule($deal, array_filter($request->validate($this->rules(true)), fn ($v) => $v !== null)), 'Meeting scheduled.', 201);
    }

    public function update(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('update', $meeting->deal);

        return ApiResponse::success($this->meetings->update($meeting, $request->validate($this->rules(false))), 'Meeting updated.');
    }
}
