<?php

namespace App\Modules\Outreach\Jobs;

use App\Modules\Outreach\Application\EmailSendingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Duplicate protection does not rely on queue uniqueness: the delivery row is
 * locked (SELECT ... FOR UPDATE) and only queued/failed deliveries are sent.
 */
class SendEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries;

    public int $timeout;

    public function __construct(public readonly int $deliveryId)
    {
        $this->onQueue('emails');
        $this->tries = (int) config('outreach.send_job.tries', 3);
        $this->timeout = (int) config('outreach.send_job.timeout', 120);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return config('outreach.send_job.backoff', [60, 300, 900]);
    }

    public function handle(EmailSendingService $service): void
    {
        $service->deliver($this->deliveryId, $this->attempts());
    }

    public function failed(?Throwable $e): void
    {
        app(EmailSendingService::class)->markFailed($this->deliveryId, $e?->getMessage() ?? 'Unknown error');
    }
}
