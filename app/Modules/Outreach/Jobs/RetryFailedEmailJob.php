<?php

namespace App\Modules\Outreach\Jobs;

use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Outreach\Application\EmailSendingService;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/** Re-queues failed deliveries (scheduled hourly or dispatched manually). Eligibility is re-checked. */
class RetryFailedEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly ?int $deliveryId = null, public readonly int $maxAgeHours = 48)
    {
        $this->onQueue('emails');
    }

    public function handle(EmailSendingService $service): void
    {
        EmailDelivery::query()->where('status', 'failed')
            ->when($this->deliveryId, fn ($q) => $q->whereKey($this->deliveryId), fn ($q) => $q->where('failed_at', '>=', now()->subHours($this->maxAgeHours))->where('attempts', '<', 6))
            ->each(function (EmailDelivery $delivery) use ($service) {
                try {
                    $service->retry($delivery);
                } catch (BusinessRuleException $e) {
                    Log::channel('outreach')->info('email.retry_skipped', ['delivery' => $delivery->uuid, 'reason' => $e->getMessage()]);
                }
            });
    }
}
