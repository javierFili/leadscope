<?php

namespace App\Modules\Discovery\Domain\DTOs;

/**
 * What a provider allows us to store and for how long.
 *  - permanentFields: identifiers that may be kept indefinitely (e.g. Google place_id)
 *  - retentionDays : max cache time for any other provider content (null = no limit)
 *  - snapshotFields: raw fields kept as provenance snapshot (subject to retention)
 */
final class ProviderPersistencePolicy
{
    /**
     * @param  list<string>  $permanentFields
     * @param  list<string>  $snapshotFields
     */
    public function __construct(
        public readonly array $permanentFields,
        public readonly ?int $retentionDays,
        public readonly array $snapshotFields,
        public readonly ?string $attribution,
        public readonly int $maxResultsPerSearch,
    ) {}

    public function expiresAt(): ?\DateTimeInterface
    {
        return $this->retentionDays !== null ? now()->addDays($this->retentionDays) : null;
    }
}
