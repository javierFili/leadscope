<?php

namespace App\Modules\Compliance\Domain\DTOs;

use DateTimeInterface;

final class CommunicationContext
{
    public function __construct(
        public readonly ?string $email,
        public readonly ?int $companyId = null,
        public readonly string $channel = 'email',
        public readonly string $purpose = 'commercial_outreach',
        public readonly ?string $contactSource = null,
        public readonly ?DateTimeInterface $contactFoundAt = null,
        public readonly ?DateTimeInterface $contactVerifiedAt = null,
    ) {}
}
