<?php

namespace App\Modules\SecurityAssessment\Infrastructure;

use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Infrastructure\Dns\DnsOverHttpsClient;
use App\Modules\SecurityAssessment\Domain\Contracts\DnssecValidator;
use App\Modules\SecurityAssessment\Domain\DTOs\DnssecStatus;

/** DS record at the parent = zone signed; AD flag from the validating resolver = chain validated. */
class DohDnssecValidator implements DnssecValidator
{
    private const DS = 43;

    public function __construct(private readonly DnsOverHttpsClient $client) {}

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function check(string $domain): DnssecStatus
    {
        try {
            $ds = $this->client->query($domain, 'DS');
            if (! in_array($ds['status'], [0, 3], true)) {
                return new DnssecStatus(null, null, 'resolver status '.$ds['status']);
            }
            $signed = collect($ds['answers'])->contains(fn ($a) => $a['type'] === self::DS);
            $a = $signed ? $this->client->query($domain, 'A') : null;

            return new DnssecStatus($signed, $a ? $a['ad'] : null);
        } catch (IntegrationException $e) {
            return new DnssecStatus(null, null, $e->getMessage());
        }
    }
}
