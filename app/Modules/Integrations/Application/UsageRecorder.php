<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Integrations\Domain\Exceptions\UsageLimitExceededException;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;

class UsageRecorder
{
    public function __construct(private readonly CorrelationContext $correlation) {}

    public function record(string $provider, string $operation, string $unit, int $quantity, ?float $costUsd = null, ?string $model = null, ?int $integrationLogId = null): void
    {
        ProviderUsageLog::create([
            'provider' => $provider,
            'operation' => $operation,
            'unit' => $unit,
            'quantity' => $quantity,
            'estimated_cost_usd' => $costUsd,
            'model' => $model,
            'integration_log_id' => $integrationLogId,
            'correlation_id' => $this->correlation->get(),
        ]);
    }

    public function monthlyQuantity(string $provider, string $unit = 'request'): int
    {
        return (int) ProviderUsageLog::query()->where('provider', $provider)->where('unit', $unit)
            ->where('created_at', '>=', now()->startOfMonth())->sum('quantity');
    }

    /** Hard cost-control stop. $limit <= 0 means unlimited. */
    public function assertWithinMonthlyLimit(string $provider, int $limit, int $needed = 1): void
    {
        if ($limit > 0 && $this->monthlyQuantity($provider) + $needed > $limit) {
            throw UsageLimitExceededException::for($provider, "Limit: {$limit} requests/month.");
        }
    }
}
