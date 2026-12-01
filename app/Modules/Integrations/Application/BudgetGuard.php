<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Integrations\Domain\Exceptions\BudgetExceededException;
use App\Modules\Integrations\Domain\Models\ProviderBudget;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;
use Illuminate\Support\Facades\Cache;

/**
 * Monthly spending limits (table provider_budgets): one optional row per provider
 * plus an optional "global" row. Paid calls ask before spending; when a limit would
 * be exceeded the call is not made (BudgetExceededException). Local features (CRM,
 * notes, compliance, local analyzers) never go through here, so they keep working.
 */
class BudgetGuard
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** Recorded (estimated) spend of the current calendar month; null provider = all providers. */
    public function spentThisMonth(?string $provider = null): float
    {
        return (float) ProviderUsageLog::query()
            ->when($provider, fn ($q) => $q->where('provider', $provider))
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('estimated_cost_usd');
    }

    /** Throws when spending $estimatedUsd more would exceed the provider or the global budget. */
    public function assertCanSpend(string $provider, float $estimatedUsd = 0.0): void
    {
        foreach ($this->budgetsFor($provider) as $budget) {
            $spent = $this->spentThisMonth($budget->scope === ProviderBudget::GLOBAL ? null : $provider);
            if ($spent + $estimatedUsd > $budget->monthly_limit_usd) {
                $this->alertOnce($budget, 'exceeded', $spent);
                throw BudgetExceededException::for($provider, $budget->scope, $budget->monthly_limit_usd);
            }
            if ($budget->monthly_limit_usd > 0 && ($spent + $estimatedUsd) >= $budget->monthly_limit_usd * $budget->alert_threshold_pct / 100) {
                $this->alertOnce($budget, 'threshold', $spent);
            }
        }
    }

    public function canSpend(string $provider, float $estimatedUsd = 0.0): bool
    {
        try {
            $this->assertCanSpend($provider, $estimatedUsd);

            return true;
        } catch (BudgetExceededException) {
            return false;
        }
    }

    /** @return list<array{scope: string, limit: float, spent: float, alert_pct: int, active: bool, percent: ?float}> */
    public function status(): array
    {
        return ProviderBudget::query()->orderByRaw("scope = 'global' DESC")->orderBy('scope')->get()
            ->map(function (ProviderBudget $b) {
                $spent = round($this->spentThisMonth($b->scope === ProviderBudget::GLOBAL ? null : $b->scope), 4);

                return [
                    'scope' => $b->scope, 'limit' => $b->monthly_limit_usd, 'spent' => $spent, 'alert_pct' => $b->alert_threshold_pct,
                    'active' => $b->active, 'percent' => $b->monthly_limit_usd > 0 ? round($spent / $b->monthly_limit_usd * 100, 1) : null,
                ];
            })->all();
    }

    /** @return iterable<ProviderBudget> */
    private function budgetsFor(string $provider): iterable
    {
        return ProviderBudget::query()->where('active', true)->whereIn('scope', [$provider, ProviderBudget::GLOBAL])->get();
    }

    private function alertOnce(ProviderBudget $budget, string $type, float $spent): void
    {
        $key = "budget_alert:{$budget->scope}:{$type}:".now()->format('Y-m');
        if (! Cache::add($key, true, now()->endOfMonth())) {
            return;
        }
        $this->activity->log('Integrations', "budget.{$type}", $type === 'exceeded'
            ? 'Monthly budget reached for :scope (:spent of :limit USD): paid calls are blocked'
            : 'Monthly budget alert for :scope: :spent of :limit USD used', properties: ['scope' => $budget->scope], level: 'warning',
            replace: ['scope' => $budget->scope, 'spent' => number_format($spent, 2), 'limit' => number_format($budget->monthly_limit_usd, 2)]);
    }
}
