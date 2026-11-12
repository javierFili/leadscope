<?php

namespace App\Modules\Discovery\Domain\Contracts;

use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\DTOs\DiscoveryResult;

interface DiscoveryProviderInterface
{
    public function search(DiscoveryCriteria $criteria): DiscoveryResult;

    public function getProviderName(): string;

    /** @return array<string, mixed> e.g. ['text_search' => true, 'nearby_search' => true, 'max_results' => 60] */
    public function getCapabilities(): array;
}
