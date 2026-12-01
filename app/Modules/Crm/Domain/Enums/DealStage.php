<?php

namespace App\Modules\Crm\Domain\Enums;

use App\Modules\Leads\Domain\Enums\CommercialStatus;

/** The 12 pipeline stages of a deal, in order. Won and Lost close the deal. */
enum DealStage: string
{
    case Discovered = 'discovered';
    case Investigated = 'investigated';
    case Qualified = 'qualified';
    case ContactPrepared = 'contact_prepared';
    case Approved = 'approved';
    case Contacted = 'contacted';
    case Replied = 'replied';
    case MeetingScheduled = 'meeting_scheduled';
    case ProposalSent = 'proposal_sent';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Discovered => 'Discovered',
            self::Investigated => 'Investigated',
            self::Qualified => 'Qualified',
            self::ContactPrepared => 'Contact prepared',
            self::Approved => 'Approved',
            self::Contacted => 'Contacted',
            self::Replied => 'Replied',
            self::MeetingScheduled => 'Meeting scheduled',
            self::ProposalSent => 'Proposal sent',
            self::Negotiation => 'Negotiation',
            self::Won => 'Won',
            self::Lost => 'Lost',
        };
    }

    public function position(): int
    {
        return array_search($this, self::cases(), true);
    }

    public function isBefore(self $other): bool
    {
        return $this->position() < $other->position();
    }

    public function isClosed(): bool
    {
        return $this === self::Won || $this === self::Lost;
    }

    /** One-way map deal stage → account status (docs/LEADSCOPE_2_MIGRATION_PLAN.md §3). */
    public function commercialStatus(): CommercialStatus
    {
        return match ($this) {
            self::Discovered => CommercialStatus::New,
            self::Investigated => CommercialStatus::InReview,
            self::Qualified, self::ContactPrepared, self::Approved => CommercialStatus::Interesting,
            self::Contacted => CommercialStatus::Contacted,
            self::Replied, self::MeetingScheduled, self::ProposalSent, self::Negotiation => CommercialStatus::FollowUp,
            self::Won => CommercialStatus::Converted,
            self::Lost => CommercialStatus::Discarded,
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => ! $s->isClosed()));
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
