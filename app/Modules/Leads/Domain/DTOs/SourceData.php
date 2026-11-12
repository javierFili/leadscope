<?php

namespace App\Modules\Leads\Domain\DTOs;

use DateTimeInterface;

/** Provenance information attached to a company write. */
final class SourceData
{
    /** @param array<string, mixed>|null $payload minimal snapshot allowed by the provider policy */
    public function __construct(
        public readonly string $provider,
        public readonly string $sourceType = 'provider',
        public readonly ?string $externalId = null,
        public readonly ?array $payload = null,
        public readonly ?string $attribution = null,
        public readonly ?DateTimeInterface $expiresAt = null,
        public readonly ?int $discoveryRunId = null,
    ) {}

    public static function manual(): self
    {
        return new self(provider: 'manual', sourceType: 'manual');
    }
}
