<?php

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\Meeting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MeetingService
{
    public const FIELDS = ['scheduled_at', 'duration_min', 'channel', 'location', 'attendees', 'agenda', 'notes', 'outcome'];

    public function __construct(private readonly DealService $deals) {}

    /** Scheduling is a human action, so the deal moves forward to "Meeting scheduled". */
    public function schedule(Deal $deal, array $data): Meeting
    {
        return DB::transaction(function () use ($deal, $data) {
            $meeting = $deal->meetings()->create(array_intersect_key($data, array_flip(self::FIELDS)) + ['company_id' => $deal->company_id, 'created_by' => Auth::id()]);
            CrmActivity::create([
                'company_id' => $deal->company_id, 'deal_id' => $deal->id, 'user_id' => Auth::id(), 'type' => ActivityType::Meeting, 'direction' => 'outbound',
                'subject' => 'Meeting scheduled', 'due_at' => $meeting->scheduled_at, 'related_type' => 'meeting', 'related_id' => $meeting->id, 'automatic' => true,
            ]);
            if ($deal->isOpen() && $deal->stage->isBefore(DealStage::MeetingScheduled)) {
                $this->deals->moveStage($deal, DealStage::MeetingScheduled, ['reason' => 'Meeting scheduled'], false, 'meeting.scheduled');
            }
            $this->deals->refreshNextActivity($deal);

            return $meeting;
        });
    }

    public function update(Meeting $meeting, array $data): Meeting
    {
        return DB::transaction(function () use ($meeting, $data) {
            $meeting->update(array_intersect_key($data, array_flip(self::FIELDS)));
            $activity = CrmActivity::where(['related_type' => 'meeting', 'related_id' => $meeting->id])->first();
            if ($activity) {
                $activity->update(['due_at' => $meeting->scheduled_at, 'done_at' => $meeting->outcome ? ($activity->done_at ?? now()) : null, 'outcome' => $meeting->outcome]);
            }
            $this->deals->refreshNextActivity($meeting->deal);

            return $meeting;
        });
    }
}
