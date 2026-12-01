<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Integrations\Domain\Models\ProviderBudget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Edition of monthly budgets (Integrations › Costs). Every change is audited. */
class BudgetService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{monthly_limit_usd: float|int|string, alert_threshold_pct: int|string, active: bool} $data */
    public function save(string $scope, array $data): ProviderBudget
    {
        return DB::transaction(function () use ($scope, $data) {
            $budget = ProviderBudget::query()->firstOrNew(['scope' => $scope]);
            $old = $budget->exists ? $budget->only(['monthly_limit_usd', 'alert_threshold_pct', 'active']) : [];
            $budget->fill([
                'monthly_limit_usd' => (float) $data['monthly_limit_usd'],
                'alert_threshold_pct' => (int) $data['alert_threshold_pct'],
                'active' => (bool) $data['active'],
                'updated_by' => Auth::id(),
            ])->save();
            $this->audit->record('integration.budget_saved', 'provider_budget', $budget->id, $old, $budget->only(['scope', 'monthly_limit_usd', 'alert_threshold_pct', 'active']));

            return $budget;
        });
    }
}
