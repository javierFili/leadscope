<?php

namespace App\Modules\Crm\Application;

use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Calls, notes, tasks… on a company (optionally on one of its deals). Keeps the deal's next activity up to date. */
class ActivityService
{
    public function __construct(private readonly DealService $deals) {}

    /** @param array<string, mixed> $data */
    public function log(Company $company, array $data, ?Deal $deal = null): CrmActivity
    {
        if ($deal && $deal->company_id !== $company->id) {
            throw new BusinessRuleException('The deal belongs to another company.', 'deal_mismatch');
        }

        return DB::transaction(function () use ($company, $data, $deal) {
            $type = ActivityType::from($data['type']);
            $activity = CrmActivity::create([
                'company_id' => $company->id, 'deal_id' => $deal?->id, 'user_id' => Auth::id(), 'type' => $type,
                'direction' => $data['direction'] ?? ($type === ActivityType::Note || $type === ActivityType::Task ? 'internal' : 'outbound'),
                'subject' => $data['subject'], 'body' => $data['body'] ?? null, 'due_at' => $data['due_at'] ?? null,
                // A task with a due date is pending; anything else is recorded as already done.
                'done_at' => ($data['due_at'] ?? null) ? null : ($data['done_at'] ?? now()), 'outcome' => $data['outcome'] ?? null,
                'company_person_id' => $data['company_person_id'] ?? null,
            ]);
            if ($deal) {
                $this->deals->refreshNextActivity($deal);
            }

            return $activity;
        });
    }

    public function complete(CrmActivity $activity, ?string $outcome = null): CrmActivity
    {
        if ($activity->done_at) {
            throw new BusinessRuleException('This activity is already done.', 'already_done');
        }
        $activity->update(['done_at' => now(), 'outcome' => $outcome ?? $activity->outcome]);
        if ($activity->deal) {
            $this->deals->refreshNextActivity($activity->deal);
        }

        return $activity;
    }

    /** Automatic activity from an event (email sent, meeting scheduled…). */
    public function record(Company $company, ?Deal $deal, ActivityType $type, string $subject, string $relatedType, int $relatedId, ?int $userId = null): CrmActivity
    {
        return CrmActivity::firstOrCreate(
            ['related_type' => $relatedType, 'related_id' => $relatedId, 'type' => $type],
            ['company_id' => $company->id, 'deal_id' => $deal?->id, 'user_id' => $userId, 'direction' => 'outbound', 'subject' => mb_substr($subject, 0, 255), 'done_at' => now(), 'automatic' => true],
        );
    }
}
