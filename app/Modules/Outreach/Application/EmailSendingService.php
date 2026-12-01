<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Compliance\Application\UnsubscribeLinks;
use App\Modules\Compliance\Domain\Enums\EligibilityStatus;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Events\EmailDeliveryEvent;
use App\Modules\Outreach\Jobs\SendEmailJob;
use App\Modules\Outreach\Mail\OutreachMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Queues and performs deliveries. Nothing is ever sent inside an HTTP request:
 * queue() creates an idempotent delivery and dispatches SendEmailJob after commit;
 * deliver() runs in the worker and re-checks eligibility immediately before sending.
 */
class EmailSendingService
{
    public function __construct(
        private readonly ReviewService $review,
        private readonly EmailEligibilityService $eligibility,
        private readonly UnsubscribeLinks $unsubscribe,
        private readonly ActivityLogger $activity,
        private readonly CorrelationContext $correlation,
        private readonly EmailBranding $branding,
    ) {}

    public function queue(EmailDraft $draft): EmailDelivery
    {
        $this->review->refreshEligibility($draft);
        $draft->refresh();
        if ($draft->status !== EmailStatus::EligibleForSending) {
            $reasons = implode(' ', array_map(fn ($r) => __($r), $draft->last_eligibility['reasons'] ?? []));
            throw new BusinessRuleException('This email is not eligible for sending (:status). :reasons', 'not_eligible', [], ['status' => __($draft->status->label()), 'reasons' => $reasons]);
        }
        if ($draft->approved_version !== $draft->current_version) {
            throw new BusinessRuleException('The approved version is not the current one. Request a new review.', 'approval_outdated');
        }
        if ($this->branding->missingSenderDetails()['required']) {
            throw new BusinessRuleException('Complete the sender details (company name and contact email) in Settings › Email before sending.', 'sender_details_missing');
        }
        $limit = (int) settings('email.daily_send_limit', config('outreach.daily_send_limit'));
        $today = EmailDelivery::query()->whereIn('status', ['queued', 'sending', 'sent'])->where('queued_at', '>=', now()->startOfDay())->count();
        if ($today >= $limit) {
            throw new BusinessRuleException('Daily sending limit reached (:limit).', 'daily_limit', [], ['limit' => $limit]);
        }

        try {
            return DB::transaction(function () use ($draft) {
                $delivery = EmailDelivery::create([
                    'email_draft_id' => $draft->id, 'version' => $draft->current_version, 'to_email' => $draft->to_email,
                    'cc' => $draft->cc, 'bcc' => $this->bccWithInternalCopy($draft->bcc, $draft->to_email, $draft->cc), 'subject' => $draft->subject, 'status' => 'queued',
                    'idempotency_key' => hash('sha256', $draft->uuid.'|'.$draft->current_version.'|'.$draft->to_email),
                    'queued_by' => Auth::id(), 'queued_at' => now(), 'correlation_id' => $this->correlation->get(),
                ]);
                $draft->update(['status' => EmailStatus::Queued]);
                $this->event($delivery, 'queued');
                $this->activity->log('Outreach', 'email.queued', 'Email to :email queued', 'email_delivery', $delivery->id, $draft->company_id, replace: ['email' => $delivery->to_email]);
                dispatch(new SendEmailJob($delivery->id)); // after commit

                return $delivery;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('This version has already been sent or queued for this recipient.', 'duplicate_send');
        }
    }

    /** Worker side. Returns false when nothing was sent (already sent, blocked...). */
    public function deliver(int $deliveryId, int $attempt): bool
    {
        // Lock the row so two workers can never send the same delivery.
        $delivery = DB::transaction(function () use ($deliveryId) {
            $d = EmailDelivery::query()->lockForUpdate()->find($deliveryId);
            if (! $d || ! in_array($d->status, ['queued', 'failed'], true)) {
                return null;
            }
            $d->update(['status' => 'sending', 'attempts' => $d->attempts + 1]);

            return $d;
        });
        if (! $delivery) {
            return false;
        }
        $draft = $delivery->draft()->with(['company', 'attachments.reportVersion.report.company'])->first();

        // Legal check repeated immediately before sending.
        $result = $this->eligibility->evaluate($draft);
        if (! $result->eligible()) {
            DB::transaction(function () use ($delivery, $draft, $result) {
                $delivery->update(['status' => 'suppressed', 'error_message' => implode(' ', $result->reasons)]);
                $draft->update(['status' => match ($result->status) {
                    EligibilityStatus::OptedOut => EmailStatus::OptedOut,
                    EligibilityStatus::Suppressed => EmailStatus::Suppressed,
                    default => EmailStatus::Approved,
                }]);
            });
            $this->event($delivery, 'suppressed', ['status' => $result->status->value, 'reasons' => $result->reasons]);
            $this->activity->log('Outreach', 'email.blocked', 'Email to :email blocked before sending: :status', 'email_delivery', $delivery->id, $draft->company_id, level: 'warning', replace: ['email' => $delivery->to_email, 'status' => ['t' => str_replace('_', ' ', $result->status->value)]]);

            return false;
        }

        $draft->update(['status' => EmailStatus::Sending]);
        $this->event($delivery, 'sending', ['attempt' => $attempt]);
        $version = $draft->versions()->where('version', $delivery->version)->firstOrFail();
        $files = $draft->attachments->map(fn ($a) => ['path' => $a->reportVersion->file_path, 'name' => $a->filename])->all();

        try {
            $pending = Mail::mailer(config('mail.default'))->to($delivery->to_email);
            if ($delivery->cc) {
                $pending->cc($delivery->cc);
            }
            if ($delivery->bcc) {
                $pending->bcc($delivery->bcc);
            }
            $sent = $pending->send(new OutreachMail($delivery, $version, $this->unsubscribe->for($delivery->to_email, $draft->company_id), $files));
        } catch (Throwable $e) {
            $delivery->update(['status' => 'queued', 'error_message' => mb_substr($e->getMessage(), 0, 1000)]);
            $draft->update(['status' => EmailStatus::Queued]);
            $this->event($delivery, 'attempt_failed', ['attempt' => $attempt, 'error' => mb_substr($e->getMessage(), 0, 300)]);
            Log::channel('outreach')->warning('email.attempt_failed', ['delivery' => $delivery->uuid, 'attempt' => $attempt, 'error' => $e->getMessage()]);
            throw $e;
        }

        DB::transaction(function () use ($delivery, $draft, $sent) {
            $delivery->update(['status' => 'sent', 'sent_at' => now(), 'message_id' => $sent?->getMessageId(), 'error_message' => null]);
            $draft->update(['status' => EmailStatus::Sent]);
            $draft->company->forceFill(['last_email_sent_at' => now()])->save(); // "Email sent" leads tab
        });
        $this->event($delivery, 'sent', ['message_id' => $delivery->message_id]);
        $this->activity->log('Outreach', 'email.sent', 'Email sent to :email', 'email_delivery', $delivery->id, $draft->company_id, userId: $delivery->queued_by, replace: ['email' => $delivery->to_email]);
        Log::channel('outreach')->info('email.sent', ['delivery' => $delivery->uuid]);

        return true;
    }

    public function markFailed(int $deliveryId, string $error): void
    {
        $delivery = EmailDelivery::find($deliveryId);
        if (! $delivery || $delivery->status === 'sent') {
            return;
        }
        $delivery->update(['status' => 'failed', 'failed_at' => now(), 'error_message' => mb_substr($error, 0, 1000)]);
        $delivery->draft->update(['status' => EmailStatus::Failed]);
        $this->event($delivery, 'failed', ['error' => mb_substr($error, 0, 300)]);
        $this->activity->log('Outreach', 'email.failed', 'Email to :email failed: :error', 'email_delivery', $delivery->id, $delivery->draft->company_id, userId: $delivery->queued_by, level: 'error', replace: ['email' => $delivery->to_email, 'error' => mb_substr($error, 0, 150)]);
    }

    public function retry(EmailDelivery $delivery): EmailDelivery
    {
        if ($delivery->status !== 'failed') {
            throw new BusinessRuleException('Only failed deliveries can be retried.', 'invalid_state');
        }
        $result = $this->eligibility->evaluate($delivery->draft);
        if (! $result->eligible()) {
            throw new BusinessRuleException('The recipient is no longer eligible: :reasons', 'not_eligible', [], ['reasons' => implode(' ', array_map(fn ($r) => __($r), $result->reasons))]);
        }
        DB::transaction(function () use ($delivery) {
            $delivery->update(['status' => 'queued', 'queued_at' => now(), 'error_message' => null, 'failed_at' => null]);
            $delivery->draft->update(['status' => EmailStatus::Queued]);
            $this->event($delivery, 'retry_requested', ['by' => Auth::id()]);
            dispatch(new SendEmailJob($delivery->id));
        });

        return $delivery;
    }

    /**
     * Adds the internal copy address (Settings › Email › always_bcc, empty by default = off) as BCC.
     * It is our own mailbox, so it is not subject to the recipient eligibility check.
     */
    private function bccWithInternalCopy(?array $bcc, ?string $to, ?array $cc): ?array
    {
        $internal = strtolower(trim((string) settings('email.always_bcc', '')));
        $bcc = $bcc ?? [];
        $already = array_map('strtolower', array_merge([(string) $to], $cc ?? [], $bcc));
        if ($internal !== '' && filter_var($internal, FILTER_VALIDATE_EMAIL) && ! in_array($internal, $already, true)) {
            $bcc[] = $internal;
        }

        return $bcc ?: null;
    }

    private function event(EmailDelivery $delivery, string $event, array $details = []): void
    {
        $delivery->events()->create(['event' => $event, 'details' => $details ?: null]);
        EmailDeliveryEvent::dispatch($delivery, $event, $details);
    }
}
