<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Integrations\Domain\Models\IntegrationLog;
use Illuminate\Http\Client\Response;

final class SentRequest
{
    public function __construct(
        public readonly Response $response,
        public readonly IntegrationLog $log,
        public readonly int $attempts,
        public readonly int $durationMs,
    ) {}
}
