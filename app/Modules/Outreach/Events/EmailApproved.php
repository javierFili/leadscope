<?php

namespace App\Modules\Outreach\Events;

use App\Modules\Outreach\Domain\Models\EmailDraft;
use Illuminate\Foundation\Events\Dispatchable;

/** A reviewer approved a version of an email draft (listened to by the CRM; Outreach never depends on it). */
class EmailApproved
{
    use Dispatchable;

    public function __construct(public readonly EmailDraft $draft, public readonly int $reviewerId) {}
}
