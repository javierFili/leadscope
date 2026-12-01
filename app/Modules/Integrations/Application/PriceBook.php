<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Integrations\Domain\Models\ProviderPrice;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;

/**
 * Unit prices per provider SKU (table provider_prices, versioned by effective_from).
 * Prices are configuration, not code: a missing price means "cost unknown" (null),
 * never zero. Monthly free units (e.g. Google Maps Platform free caps) are applied
 * so the recorded cost is what the provider is expected to bill.
 */
class PriceBook
{
    public function price(string $provider, string $sku): ?ProviderPrice
    {
        return ProviderPrice::query()
            ->where('provider', $provider)->where('sku', $sku)
            ->whereDate('effective_from', '<=', now()->toDateString())
            ->orderByDesc('effective_from')->first();
    }

    /** Units of this SKU already recorded in the current calendar month. */
    public function usedThisMonth(string $provider, string $sku): int
    {
        return (int) ProviderUsageLog::query()->where('provider', $provider)->where('sku', $sku)
            ->where('created_at', '>=', now()->startOfMonth())->sum('quantity');
    }

    /**
     * Billable cost of $quantity more units, given $usedBefore units already used this month.
     * Null when the SKU has no price.
     */
    public function cost(string $provider, string $sku, int $quantity, ?int $usedBefore = null): ?float
    {
        $price = $this->price($provider, $sku);
        if (! $price) {
            return null;
        }
        $usedBefore ??= $this->usedThisMonth($provider, $sku);
        $free = (int) ($price->free_units_per_month ?? 0);
        $billable = max(0, $usedBefore + $quantity - $free) - max(0, $usedBefore - $free);

        return round($billable * $price->unit_cost_usd, 8);
    }

    public function unitCost(string $provider, string $sku): ?float
    {
        return $this->price($provider, $sku)?->unit_cost_usd;
    }
}
