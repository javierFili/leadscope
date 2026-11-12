<?php

namespace App\Modules\SecurityAssessment\Domain\Contracts;

use App\Modules\SecurityAssessment\Domain\DTOs\TlsProbe;
use App\Modules\WebsiteAnalysis\Domain\DTOs\ValidatedUrl;

/**
 * Normal TLS handshakes with an already SSRF-validated host (connects only to
 * the validated public IPs, port 443). No cipher-suite enumeration.
 */
interface TlsInspector
{
    public function inspect(ValidatedUrl $target): TlsProbe;

    /** Whether the server accepts a legacy protocol ("tlsv1.0", "tlsv1.1"); null when it cannot be determined. */
    public function acceptsProtocol(ValidatedUrl $target, string $protocol): ?bool;
}
