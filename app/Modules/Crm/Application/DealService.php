<?php

namespace App\Modules\Crm\Application;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Enums\LostReason;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\DealStageHistory;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Every write on a deal. Stage changes always leave a history row and update the account status.
 * Automatic moves (from events) only go forward and never close a deal; closing is always a human decision.
 */
class DealService
{
    public const CONTENT = ['title', 'owner_id', 'company_person_id', 'service_codes', 'estimated_amount', 'currency', 'probability', 'expected_close_date', 'source'];

    public function __construct(private readonly ActivityLogger $activity, private readonly AccountStatusSync $account) {}

    /** @param array<string, mixed> $data */
    public function create(Company $company, array $data = [], bool $automatic = false, ?string $triggeredBy = null): Deal
    {
        $stage = DealStage::tryFrom((string) ($data['stage'] ?? '')) ?? DealStage::Discovered;
        if ($stage->isClosed() && ! $automatic) { // only migrations create closed deals (crm:backfill-deals)
            throw new BusinessRuleException('A deal cannot be created already won or lost.', 'invalid_stage');
        }

        return DB::transaction(function () use ($company, $data, $stage, $automatic, $triggeredBy) {
            $deal = Deal::create(array_intersect_key($data, array_flip([...self::CONTENT, 'created_by_backfill'])) + [
                'company_id' => $company->id,
                'title' => $company->name,
                'owner_id' => $company->assigned_to ?? Auth::id(),
                'currency' => settings('general.currency', 'USD'),
                'stage' => $stage,
                'created_by' => Auth::id(),
            ] + ($stage->isClosed() ? ['closed_at' => now(), $stage === DealStage::Won ? 'won_at' : 'lost_at' => now()] : []));
            $this->history($deal, null, $stage, $data['reason'] ?? null, $automatic, $triggeredBy);
            $this->account->sync($deal);
            $this->activity->log('Crm', 'deal.created', 'Deal “:title” created (:stage)', 'deal', $deal->id, $company->id, replace: ['title' => $deal->title, 'stage' => ['t' => $stage->label()]]);

            return $deal;
        });
    }

    /** @param array<string, mixed> $data Content only; the stage changes through moveStage(). */
    public function update(Deal $deal, array $data): Deal
    {
        $deal->fill(array_intersect_key($data, array_flip(self::CONTENT)));
        $dirty = array_keys($deal->getDirty());
        $deal->save();
        if ($dirty) {
            $this->activity->log('Crm', 'deal.updated', 'Deal “:title” updated', 'deal', $deal->id, $deal->company_id, ['fields' => $dirty], replace: ['title' => $deal->title]);
        }

        return $deal;
    }

    /**
     * @param  array{reason?: ?string, lost_reason?: ?string, lost_notes?: ?string, won_amount?: mixed}  $details
     */
    public function moveStage(Deal $deal, DealStage $to, array $details = [], bool $automatic = false, ?string $triggeredBy = null): Deal
    {
        $from = $deal->stage;
        if ($from === $to) {
            return $deal;
        }
        if ($to === DealStage::Lost && ! LostReason::tryFrom((string) ($details['lost_reason'] ?? ''))) {
            throw new BusinessRuleException('Choose the reason why the deal was lost.', 'lost_reason_required');
        }
        if ($to === DealStage::Won && (! isset($details['won_amount']) || ! is_numeric($details['won_amount']) || $details['won_amount'] < 0)) {
            throw new BusinessRuleException('Enter the real amount won (it can be 0).', 'won_amount_required');
        }

        return DB::transaction(function () use ($deal, $from, $to, $details, $automatic, $triggeredBy) {
            $changes = ['stage' => $to];
            if ($from->isClosed()) { // reopening clears the outcome
                $changes += ['won_amount' => null, 'won_at' => null, 'lost_at' => null, 'lost_reason' => null, 'lost_notes' => null, 'closed_at' => null];
            }
            if ($to === DealStage::Won) {
                $changes = ['won_amount' => $details['won_amount'], 'won_at' => now(), 'closed_at' => now(), 'lost_reason' => null, 'lost_notes' => null, 'lost_at' => null] + $changes;
            }
            if ($to === DealStage::Lost) {
                $changes = ['lost_reason' => $details['lost_reason'], 'lost_notes' => $details['lost_notes'] ?? null, 'lost_at' => now(), 'closed_at' => now(), 'won_amount' => null, 'won_at' => null] + $changes;
            }
            if ($deal->suggested_stage && ($to->isClosed() || ! $to->isBefore($deal->suggested_stage))) { // suggestion reached or obsolete
                $changes += ['suggested_stage' => null, 'suggested_reason' => null, 'suggested_at' => null];
            }
            $deal->update($changes);
            $this->history($deal, $from, $to, $details['reason'] ?? null, $automatic, $triggeredBy);
            $this->account->sync($deal);
            $this->activity->log('Crm', 'deal.stage_changed', 'Deal “:title” moved to :stage', 'deal', $deal->id, $deal->company_id,
                ['from' => $from->value, 'to' => $to->value, 'automatic' => $automatic, 'triggered_by' => $triggeredBy], replace: ['title' => $deal->title, 'stage' => ['t' => $to->label()]]);

            return $deal;
        });
    }

    /** Automatic forward move after a verified fact (e.g. an email was really sent). Never closes or moves back. */
    public function advance(Deal $deal, DealStage $to, string $triggeredBy, ?string $reason = null): Deal
    {
        if (! $deal->isOpen() || $to->isClosed() || ! $deal->stage->isBefore($to)) {
            return $deal;
        }

        return $this->moveStage($deal, $to, ['reason' => $reason], true, $triggeredBy);
    }

    /** Proposes a stage that a human must confirm (e.g. email approved → Approved). */
    public function suggest(Deal $deal, DealStage $to, string $reason): Deal
    {
        if ($deal->isOpen() && ! $to->isClosed() && $deal->stage->isBefore($to)) {
            $deal->update(['suggested_stage' => $to, 'suggested_reason' => mb_substr($reason, 0, 255), 'suggested_at' => now()]);
        }

        return $deal;
    }

    public function acceptSuggestion(Deal $deal): Deal
    {
        if (! $deal->suggested_stage) {
            throw new BusinessRuleException('This deal has no suggested stage.', 'no_suggestion');
        }
        $to = $deal->suggested_stage;
        $reason = $deal->suggested_reason;
        $deal->update(['suggested_stage' => null, 'suggested_reason' => null, 'suggested_at' => null]);

        return $deal->stage->isBefore($to) ? $this->moveStage($deal, $to, ['reason' => $reason], false, 'suggestion_accepted') : $deal;
    }

    public function dismissSuggestion(Deal $deal): Deal
    {
        $deal->update(['suggested_stage' => null, 'suggested_reason' => null, 'suggested_at' => null]);

        return $deal;
    }

    /** next_activity_at = earliest pending task/activity or upcoming meeting. */
    public function refreshNextActivity(Deal $deal): void
    {
        $task = $deal->activities()->reorder()->whereNull('done_at')->whereNotNull('due_at')->min('due_at');
        $meeting = $deal->meetings()->reorder()->whereNull('outcome')->where('scheduled_at', '>=', now())->min('scheduled_at');
        $next = collect([$task, $meeting])->filter()->min();
        $deal->forceFill(['next_activity_at' => $next])->save();
    }

    public function delete(Deal $deal): void
    {
        $deal->delete();
        $this->activity->log('Crm', 'deal.deleted', 'Deal “:title” deleted', 'deal', $deal->id, $deal->company_id, level: 'warning', replace: ['title' => $deal->title]);
    }

    /** The open deal events attach to: the most recently updated open deal of the company. */
    public function openDealFor(int $companyId): ?Deal
    {
        return Deal::query()->open()->where('company_id', $companyId)->latest('updated_at')->latest('id')->first();
    }

    private function history(Deal $deal, ?DealStage $from, DealStage $to, ?string $reason, bool $automatic, ?string $triggeredBy): void
    {
        DealStageHistory::create([
            'deal_id' => $deal->id, 'from_stage' => $from, 'to_stage' => $to, 'reason' => $reason ? mb_substr($reason, 0, 500) : null,
            'user_id' => $automatic ? null : Auth::id(), 'automatic' => $automatic, 'triggered_by' => $triggeredBy, 'created_at' => now(),
        ]);
    }
}
