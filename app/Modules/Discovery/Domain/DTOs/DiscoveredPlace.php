<?php

namespace App\Modules\Discovery\Domain\DTOs;

use App\Modules\Leads\Domain\DTOs\CompanyData;

final class DiscoveredPlace
{
    /** @param array<string, mixed>|null $snapshot minimal raw data allowed by the provider policy */
    public function __construct(
        public readonly string $externalId,
        public readonly CompanyData $company,
        public readonly ?array $snapshot = null,
    ) {}
}
