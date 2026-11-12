<?php

namespace App\Modules\SecurityAssessment\Domain\DTOs;

final class DnssecStatus
{
    /** @param ?bool $signed DS record published at the parent; null = unknown */
    public function __construct(public readonly ?bool $signed, public readonly ?bool $validated = null, public readonly ?string $error = null) {}
}
