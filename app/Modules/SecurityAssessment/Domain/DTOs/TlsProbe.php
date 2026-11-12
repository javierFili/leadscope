<?php

namespace App\Modules\SecurityAssessment\Domain\DTOs;

/** Observable facts of one TLS handshake with the analyzed host (no certificate private data). */
final class TlsProbe
{
    /**
     * @param  array{subject_cn: ?string, san: list<string>, issuer: ?string, issuer_org: ?string, valid_from: ?int, valid_to: ?int, self_signed: bool, signature: ?string}|null  $certificate
     */
    public function __construct(
        public readonly bool $connected,
        public readonly ?bool $verified = null,
        public readonly ?string $verifyError = null,
        public readonly ?string $protocol = null,
        public readonly ?string $cipher = null,
        public readonly ?int $cipherBits = null,
        public readonly ?array $certificate = null,
        public readonly int $chainLength = 0,
        public readonly ?string $error = null,
    ) {}

    public static function failed(string $error): self
    {
        return new self(false, error: $error);
    }
}
