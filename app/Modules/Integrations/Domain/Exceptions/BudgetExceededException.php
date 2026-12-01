<?php

namespace App\Modules\Integrations\Domain\Exceptions;

/** A monthly budget (provider or global) would be exceeded: the paid call is not made. Not retryable. */
class BudgetExceededException extends IntegrationException
{
    public static function for(string $provider, string $scope, float $limit): self
    {
        return new self(
            __('Monthly budget reached (:scope: :limit USD). The paid call to [:provider] was not made; raise the budget in Integrations › Costs or wait for next month.', [
                'scope' => $scope, 'limit' => number_format($limit, 2), 'provider' => $provider,
            ]),
            $provider, false, null, 'budget_exceeded',
        );
    }
}
