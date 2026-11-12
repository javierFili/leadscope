<?php

namespace App\Modules\Discovery\Application\Services;

use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Discovery\Domain\Contracts\DiscoveryProviderInterface;
use App\Modules\Discovery\Domain\Contracts\HasPersistencePolicy;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves discovery adapters declared in config('discovery.providers').
 * Adding OpenStreetMap/TomTom/PagineGialle = new adapter + one config line.
 */
class DiscoveryProviderRegistry
{
    public function __construct(private readonly Container $container) {}

    /** @return DiscoveryProviderInterface&HasPersistencePolicy */
    public function get(string $name): DiscoveryProviderInterface
    {
        $class = config("discovery.providers.{$name}");
        if (! $class) {
            throw new BusinessRuleException('Unknown discovery provider [:name].', 'unknown_provider', [], ['name' => $name]);
        }
        $provider = $this->container->make($class);
        if (! $provider instanceof DiscoveryProviderInterface || ! $provider instanceof HasPersistencePolicy) {
            throw new \LogicException("[$class] must implement DiscoveryProviderInterface and HasPersistencePolicy.");
        }

        return $provider;
    }

    /** @return list<array<string, mixed>> */
    public function describe(): array
    {
        return collect(array_keys(config('discovery.providers', [])))->map(function (string $name) {
            $provider = $this->get($name);
            $policy = $provider->persistencePolicy();

            return [
                'name' => $name,
                'available' => $provider->isAvailable(),
                'capabilities' => $provider->getCapabilities(),
                'policy' => [
                    'permanent_fields' => $policy->permanentFields,
                    'retention_days' => $policy->retentionDays,
                    'attribution' => $policy->attribution,
                    'max_results_per_search' => $policy->maxResultsPerSearch,
                ],
            ];
        })->all();
    }
}
