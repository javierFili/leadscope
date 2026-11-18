<?php

namespace App\Modules\Discovery\Domain\Contracts;

use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\DTOs\ProviderPersistencePolicy;

/** Every provider declares its own storage/retention/attribution rules. */
interface HasPersistencePolicy
{
    public function persistencePolicy(): ProviderPersistencePolicy;

    public function isAvailable(): bool;

    /** Number of billable requests a search with these criteria may need (cost control). */
    public function estimatedRequests(int $maxResults, ?DiscoveryCriteria $criteria = null): int;
}
