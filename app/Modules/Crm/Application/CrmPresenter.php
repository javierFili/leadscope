<?php

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\Communication;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\DealStageHistory;
use App\Modules\Crm\Domain\Models\Meeting;
use App\Modules\Crm\Domain\Models\Proposal;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Users\Domain\Models\User;

/** Read models of the CRM for the API (pipeline board, deal panel, company tab). */
class CrmPresenter
{
    private const BOARD_LIMIT = 500;

    /** @param array<string, mixed> $filters */
    public function board(array $filters, User $user): array
    {
        $status = $filters['status'] ?? 'open';
        $query = Deal::query()->with(['company:id,uuid,name,city,country,website_domain', 'owner:id,name'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(in_array($status, ['won', 'lost'], true), fn ($q) => $q->where('stage', $status))
            ->when($filters['stage'] ?? null, fn ($q, $s) => $q->where('stage', $s))
            ->when($filters['owner'] ?? null, fn ($q, $o) => $q->where('owner_id', $o === 'me' ? $user->id : (int) $o))
            ->when($filters['company'] ?? null, fn ($q, $c) => $q->whereHas('company', fn ($w) => $w->where('uuid', $c)))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', "%{$term}%")
                ->orWhereHas('company', fn ($c) => $c->where('name', 'like', "%{$term}%"))));

        $totals = (clone $query)->reorder()->selectRaw('stage, count(*) as n, sum(estimated_amount) as amount, sum(won_amount) as won')->groupBy('stage')->get()->keyBy(fn ($r) => $r->stage instanceof DealStage ? $r->stage->value : $r->stage);
        $deals = $query->orderByRaw('next_activity_at is null')->orderBy('next_activity_at')->latest('updated_at')->limit(self::BOARD_LIMIT)->get();

        return [
            'deals' => $deals->map(fn (Deal $d) => $this->deal($d))->all(),
            'stages' => array_map(fn (DealStage $s) => [
                'value' => $s->value, 'count' => (int) ($totals[$s->value]->n ?? 0),
                'amount' => isset($totals[$s->value]) ? (float) ($s === DealStage::Won ? $totals[$s->value]->won : $totals[$s->value]->amount) : 0.0,
            ], DealStage::cases()),
            'truncated' => $deals->count() >= self::BOARD_LIMIT,
        ];
    }

    public function deal(Deal $deal, bool $full = false): array
    {
        $deal->loadMissing(['company:id,uuid,name,city,country,website_domain,commercial_status', 'owner:id,name']);
        $data = [
            'uuid' => $deal->uuid, 'title' => $deal->title, 'stage' => $deal->stage->value, 'open' => $deal->isOpen(),
            'company' => $deal->company ? ['uuid' => $deal->company->uuid, 'name' => $deal->company->name, 'city' => $deal->company->city, 'country' => $deal->company->country, 'domain' => $deal->company->website_domain, 'commercial_status' => $deal->company->commercial_status?->value] : null,
            'owner' => $deal->owner ? ['id' => $deal->owner->id, 'name' => $deal->owner->name] : null,
            'estimated_amount' => $deal->estimated_amount !== null ? (float) $deal->estimated_amount : null, 'currency' => $deal->currency,
            'probability' => $deal->probability, 'expected_close_date' => $deal->expected_close_date?->toDateString(),
            'next_activity_at' => $deal->next_activity_at?->toIso8601String(), 'source' => $deal->source, 'service_codes' => $deal->service_codes ?? [],
            'lost_reason' => $deal->lost_reason, 'lost_notes' => $deal->lost_notes,
            'won_amount' => $deal->won_amount !== null ? (float) $deal->won_amount : null, 'won_at' => $deal->won_at?->toIso8601String(), 'lost_at' => $deal->lost_at?->toIso8601String(),
            'suggested_stage' => $deal->suggested_stage?->value, 'suggested_reason' => $deal->suggested_reason,
            'created_by_backfill' => $deal->created_by_backfill, 'created_at' => $deal->created_at?->toIso8601String(), 'updated_at' => $deal->updated_at?->toIso8601String(),
        ];
        if (! $full) {
            return $data;
        }

        return $data + [
            'history' => $deal->history()->with('user:id,name')->get()->map(fn (DealStageHistory $h) => [
                'from' => $h->from_stage?->value, 'to' => $h->to_stage->value, 'reason' => $h->reason, 'user' => $h->user?->name,
                'automatic' => $h->automatic, 'triggered_by' => $h->triggered_by, 'created_at' => $h->created_at?->toIso8601String(),
            ])->all(),
            'activities' => $deal->activities()->with('user:id,name')->limit(100)->get()->map(fn ($a) => $this->activity($a))->all(),
            'meetings' => $deal->meetings()->get()->map(fn (Meeting $m) => $this->meeting($m))->all(),
            'proposals' => $deal->proposals()->get()->map(fn (Proposal $p) => $this->proposal($p))->all(),
            'communications' => $deal->communications()->with('recorder:id,name')->limit(100)->get()->map(fn ($c) => $this->communication($c))->all(),
        ];
    }

    public function company(Company $company): array
    {
        return [
            'deals' => Deal::query()->where('company_id', $company->id)->with('owner:id,name')->latest()->get()->map(fn (Deal $d) => $this->deal($d->setRelation('company', $company)))->all(),
            'activities' => CrmActivity::query()->where('company_id', $company->id)->with(['user:id,name', 'deal:id,uuid,title'])->latest()->limit(100)->get()->map(fn ($a) => $this->activity($a))->all(),
            'communications' => Communication::query()->where('company_id', $company->id)->with('recorder:id,name')->latest('occurred_at')->limit(100)->get()->map(fn ($c) => $this->communication($c))->all(),
        ];
    }

    public function activity(CrmActivity $a): array
    {
        return [
            'uuid' => $a->uuid, 'type' => $a->type->value, 'direction' => $a->direction, 'subject' => $a->subject, 'body' => $a->body,
            'due_at' => $a->due_at?->toIso8601String(), 'done_at' => $a->done_at?->toIso8601String(), 'outcome' => $a->outcome, 'automatic' => $a->automatic,
            'overdue' => ! $a->done_at && $a->due_at?->isPast(), 'user' => $a->user?->name,
            'deal' => $a->relationLoaded('deal') && $a->deal ? ['uuid' => $a->deal->uuid, 'title' => $a->deal->title] : null,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }

    public function meeting(Meeting $m): array
    {
        return $m->only(['uuid', 'duration_min', 'channel', 'location', 'attendees', 'agenda', 'notes', 'outcome']) + ['scheduled_at' => $m->scheduled_at?->toIso8601String()];
    }

    public function proposal(Proposal $p): array
    {
        return $p->only(['uuid', 'version', 'title', 'status', 'currency', 'body_html']) + [
            'amount' => $p->amount !== null ? (float) $p->amount : null, 'sent_at' => $p->sent_at?->toIso8601String(), 'decided_at' => $p->decided_at?->toIso8601String(), 'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    public function communication(Communication $c): array
    {
        return ['id' => $c->id, 'channel' => $c->channel, 'direction' => $c->direction, 'summary' => $c->summary, 'occurred_at' => $c->occurred_at?->toIso8601String(),
            'approval_reference' => $c->approval_reference, 'recorded_by' => $c->recorder?->name, 'automatic' => $c->email_delivery_id !== null];
    }
}
