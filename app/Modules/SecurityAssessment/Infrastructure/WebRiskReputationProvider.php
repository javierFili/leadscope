<?php

namespace App\Modules\SecurityAssessment\Infrastructure;

use App\Modules\Integrations\Infrastructure\WebRisk\WebRiskClient;
use App\Modules\SecurityAssessment\Domain\Contracts\ReputationProvider;
use App\Modules\SecurityAssessment\Domain\DTOs\ReputationVerdict;

class WebRiskReputationProvider implements ReputationProvider
{
    public function __construct(private readonly WebRiskClient $client) {}

    public function name(): string
    {
        return 'Google Web Risk';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function check(string $url): ReputationVerdict
    {
        $threats = $this->client->search($url);

        return new ReputationVerdict($threats !== [], $threats, $this->name());
    }
}
