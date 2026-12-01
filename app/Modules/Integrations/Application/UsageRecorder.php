<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Integrations\Domain\Exceptions\UsageLimitExceededException;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;

class UsageRecorder
{
    public function __construct(
        private readonly CorrelationContext $correlation,
        private readonly PriceBook $prices,
        private readonly UsageContext $context,
    ) {}

    /**
     * $costUsd wins when given (backwards compatible). Otherwise, when a $sku is given and
     * priced in provider_prices, the cost is computed (monthly free units applied); an
     * unpriced SKU keeps the cost unknown (null), never zero.
     * Attribution (company, AI analysis, tier) comes from UsageContext.
     */
    public function record(string $provider, string $operation, string $unit, int $quantity, ?float $costUsd = null, ?string $model = null, ?int $integrationLogId = null, ?string $sku = null): void
    {
        $unitCost = $sku !== null ? $this->prices->unitCost($provider, $sku) : null;
        if ($costUsd === null && $sku !== null) {
            $costUsd = $this->prices->cost($provider, $sku, $quantity);
        }
        $context = $this->context->current();

        ProviderUsageLog::create([
            'provider' => $provider,
            'operation' => $operation,
            'unit' => $unit,
            'sku' => $sku,
            'quantity' => $quantity,
            'estimated_cost_usd' => $costUsd,
            'unit_cost_usd' => $unitCost,
            'model' => $model,
            'company_id' => $context['company_id'],
            'ai_analysis_id' => $context['ai_analysis_id'],
            'tier' => $context['tier'],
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
