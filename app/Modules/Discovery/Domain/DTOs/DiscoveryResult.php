<?php

namespace App\Modules\Discovery\Domain\DTOs;

final class DiscoveryResult
{
    /**
     * @param  list<DiscoveredPlace>  $places
     * @param  list<array{operation: string, request: array, page: int, results: int, success: bool, error: ?string, duration_ms: ?int}>  $queries
     * @param  list<array{external_id: string, name: string, reason: string}>  $filteredOut
     */
    public function __construct(
        public readonly array $places,
        public readonly array $queries = [],
        public readonly array $filteredOut = [],
        public readonly bool $partial = false,
    ) {}

    public function requestsMade(): int
    {
        return count($this->queries);
    }
}
