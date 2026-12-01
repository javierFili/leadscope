<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Compliance\Domain\Enums\EligibilityStatus;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Events\EmailApproved;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Support\Facades\DB;

/** Human review workflow. Approval ≠ legal eligibility (checked right after approving). */
class ReviewService
{
    public function __construct(
        private readonly EmailEligibilityService $eligibility,
        private readonly VariableRenderer $variables,
        private readonly ActivityLogger $activity,
    ) {}

    public function submit(EmailDraft $draft, User $user): EmailDraft
    {
        $this->assertTransition($draft, EmailStatus::PendingReview);
        if (! $draft->to_email || trim($draft->subject) === '' || trim(strip_tags($draft->body_html)) === '') {
            throw new BusinessRuleException('Recipient, subject and body are required before requesting review.', 'incomplete_draft');
        }
        $pending = $this->variables->render($draft->body_html.' '.$draft->subject, $draft->company);
        if (preg_match('/\{\{\s*[a-z_]+\s*\}\}/', $draft->body_html.' '.$draft->subject)) {
            throw new BusinessRuleException('Replace the remaining {{variables}} before requesting review: :list.', 'unresolved_variables', [], ['list' => implode(', ', array_merge($pending['missing'], $pending['unknown']))]);
        }

        $draft->update(['status' => EmailStatus::PendingReview, 'submitted_at' => now()]);
        $draft->approvals()->create(['version' => $draft->current_version, 'decision' => 'submitted', 'reviewer_id' => $user->id]);
        $this->activity->log('Outreach', 'email.submitted', 'Email for “:name” submitted for review (v:version)', 'email_draft', $draft->id, $draft->company_id, replace: ['name' => $draft->company->name, 'version' => $draft->current_version]);

        return $draft;
    }

    public function decide(EmailDraft $draft, User $reviewer, string $decision, ?string $comment = null): EmailDraft
    {
        if ($draft->status !== EmailStatus::PendingReview) {
            throw new BusinessRuleException('Only emails pending review can be reviewed.', 'invalid_state');
        }
        if (in_array($decision, ['rejected', 'changes_requested'], true) && blank($comment)) {
            throw new BusinessRuleException('A comment is required when rejecting or requesting changes.', 'comment_required');
        }
        if ($decision === 'approved' && settings('email.require_review', true) && ! $reviewer->isAdministrator() && $draft->updated_by === $reviewer->id) {
            throw new BusinessRuleException('The author of the last version cannot approve it (four-eyes principle).', 'self_approval');
        }

        return DB::transaction(function () use ($draft, $reviewer, $decision, $comment) {
            $draft->approvals()->create(['version' => $draft->current_version, 'decision' => $decision, 'comment' => $comment, 'reviewer_id' => $reviewer->id]);
            match ($decision) {
                'approved' => $draft->update(['status' => EmailStatus::Approved, 'approved_by' => $reviewer->id, 'approved_at' => now(), 'approved_version' => $draft->current_version]),
                'changes_requested' => $draft->update(['status' => EmailStatus::ChangesRequested]),
                'rejected' => $draft->update(['status' => EmailStatus::Draft]),
            };
            $this->activity->log('Outreach', "email.{$decision}", 'Email for “:name” :decision by :reviewer', 'email_draft', $draft->id, $draft->company_id, replace: ['name' => $draft->company->name, 'decision' => ['t' => str_replace('_', ' ', $decision)], 'reviewer' => $reviewer->name]);

            if ($decision === 'approved') {
                $this->refreshEligibility($draft);
                EmailApproved::dispatch($draft, $reviewer->id);
            }

            return $draft->fresh();
        });
    }

    public function comment(EmailDraft $draft, User $user, string $comment): void
    {
        $draft->approvals()->create(['version' => $draft->current_version, 'decision' => 'comment', 'comment' => $comment, 'reviewer_id' => $user->id]);
    }

    /** Re-evaluates compliance for approved/blocked drafts and moves them to the matching state. */
    public function refreshEligibility(EmailDraft $draft): EmailDraft
    {
        if (! in_array($draft->status, [EmailStatus::Approved, EmailStatus::EligibleForSending, EmailStatus::Suppressed, EmailStatus::OptedOut], true)) {
            $this->eligibility->evaluate($draft);

            return $draft;
        }
        $result = $this->eligibility->evaluate($draft);
        $status = match ($result->status) {
            EligibilityStatus::Eligible => EmailStatus::EligibleForSending,
            EligibilityStatus::Suppressed => EmailStatus::Suppressed,
            EligibilityStatus::OptedOut => EmailStatus::OptedOut,
            default => EmailStatus::Approved,
        };
        if ($status !== $draft->status) {
            $draft->update(['status' => $status]);
        }

        return $draft;
    }

    private function assertTransition(EmailDraft $draft, EmailStatus $to): void
    {
        if (! $draft->status->canTransitionTo($to)) {
            throw new BusinessRuleException('Cannot move from :from to :to.', 'invalid_state', [], ['from' => __($draft->status->label()), 'to' => __($to->label())]);
        }
    }
}
