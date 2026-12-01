<?php

namespace App\Modules\Crm\Listeners;

use App\Modules\Crm\Application\DealService;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Outreach\Events\EmailApproved;

/** An approved email does not mean contact happened: the "Approved" stage is only suggested to the user. */
class SuggestApprovedStage
{
    public function __construct(private readonly DealService $deals) {}

    public function handle(EmailApproved $event): void
    {
        $deal = $this->deals->openDealFor($event->draft->company_id);
        if ($deal) {
            $this->deals->suggest($deal, DealStage::Approved, 'Email approved (v'.$event->draft->approved_version.')');
        }
    }
}
