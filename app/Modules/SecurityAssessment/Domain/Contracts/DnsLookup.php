<?php

namespace App\Modules\SecurityAssessment\Domain\Contracts;

use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;

/** Public DNS queries (A, AAAA, MX, TXT, CAA, NS). */
interface DnsLookup
{
    public function query(string $name, string $type): DnsAnswer;
}
