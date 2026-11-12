<?php

namespace App\Modules\Outreach\Events;

use App\Modules\Outreach\Domain\Models\EmailDelivery;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired on every delivery transition (queued, sending, sent, attempt_failed, failed, suppressed, retry_requested). */
class EmailDeliveryEvent
{
    use Dispatchable;

    /** @param array<string, mixed> $details */
    public function __construct(public readonly EmailDelivery $delivery, public readonly string $event, public readonly array $details = []) {}
}
