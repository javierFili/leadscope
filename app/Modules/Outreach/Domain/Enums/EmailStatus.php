<?php

namespace App\Modules\Outreach\Domain\Enums;

/** Workflow status of a draft. Legal eligibility is evaluated separately (Compliance). */
enum EmailStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case EligibleForSending = 'eligible_for_sending';
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
    case OptedOut = 'opted_out';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::PendingReview],
            self::PendingReview => [self::Approved, self::ChangesRequested, self::Draft],
            self::ChangesRequested => [self::Draft, self::PendingReview],
            self::Approved => [self::EligibleForSending, self::Suppressed, self::OptedOut, self::Draft],
            self::EligibleForSending => [self::Queued, self::Approved, self::Suppressed, self::OptedOut, self::Draft],
            self::Queued => [self::Sending, self::Suppressed, self::OptedOut, self::Failed],
            self::Sending => [self::Sent, self::Failed, self::Queued],
            self::Failed => [self::Queued, self::Draft],
            self::Suppressed, self::OptedOut => [self::Approved, self::EligibleForSending, self::Suppressed, self::OptedOut, self::Draft],
            self::Sent => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isEditable(): bool
    {
        return ! in_array($this, [self::Queued, self::Sending, self::Sent], true);
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
