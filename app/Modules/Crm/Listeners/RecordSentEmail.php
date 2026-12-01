<?php

namespace App\Modules\Crm\Listeners;

use App\Modules\Crm\Application\ActivityService;
use App\Modules\Crm\Application\CommunicationRecorder;
use App\Modules\Crm\Application\DealService;
use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\Communication;
use App\Modules\Outreach\Events\EmailDeliveryEvent;
use Illuminate\Support\Facades\DB;

/**
 * A really sent email is a verified fact: it creates the communication and the activity, and moves the company's
 * open deal forward to "Contacted" (a deal is opened when the company has none). Idempotent per delivery.
 */
class RecordSentEmail
{
    public function __construct(
        private readonly DealService $deals,
        private readonly ActivityService $activities,
        private readonly CommunicationRecorder $communications,
    ) {}

    public function handle(EmailDeliveryEvent $event): void
    {
        if ($event->event !== 'sent') {
            return;
        }
        $delivery = $event->delivery;
        $draft = $delivery->draft;
        $company = $draft?->company;
        if (! $company || Communication::where('email_delivery_id', $delivery->id)->exists()) {
            return;
        }

        DB::transaction(function () use ($delivery, $draft, $company) {
            $deal = $this->deals->openDealFor($company->id)
                ?? $this->deals->create($company, ['stage' => DealStage::Contacted->value, 'source' => 'outreach', 'owner_id' => $delivery->queued_by ?? $company->assigned_to, 'reason' => 'Email sent'], true, 'email.sent');
            $this->communications->record($company->id, $deal, [
                'channel' => 'email', 'occurred_at' => $delivery->sent_at ?? now(), 'summary' => mb_substr('Email: '.$delivery->subject, 0, 500),
                'email_delivery_id' => $delivery->id, 'approval_reference' => 'email_draft:'.$draft->uuid.'@v'.$delivery->version, 'recorded_by' => $delivery->queued_by,
            ]);
            $this->activities->record($company, $deal, ActivityType::Email, 'Email sent: '.$delivery->subject, 'email_delivery', $delivery->id, $delivery->queued_by);
            $this->deals->advance($deal, DealStage::Contacted, 'email.sent', 'Email sent to '.$delivery->to_email);
        });
    }
}
