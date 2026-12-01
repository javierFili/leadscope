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
        // Country of the RECIPIENT (ISO-3166 alpha-2): selects the contactability rule. Unknown → blocked.
        public readonly ?string $countryCode = null,
        // generic_corporate | named_professional | personal; null = inferred from the address.
        public readonly ?string $recipientType = null,
        // published_official | provider_authorized | manual | inbound | inferred; null = inferred from $contactSource.
        public readonly ?string $sourceType = null,
        // Non-email channels (phase 3): phone / public profile of the recipient.
        public readonly ?string $phone = null,
        public readonly ?string $profileUrl = null,
    ) {}
}
