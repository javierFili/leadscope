<?php

namespace App\Modules\SecurityAssessment\Domain\DTOs;

/**
 * Result of one DNS query. "not_found" (the name/record does not exist) is
 * different from "error" (the query failed: the answer is inconclusive).
 */
final class DnsAnswer
{
    public const FOUND = 'found';

    public const NOT_FOUND = 'not_found';

    public const ERROR = 'error';

    /** @param list<array<string, mixed>> $records normalized records (txt, target/pri, ip, ipv6, tag/value...) */
    public function __construct(public readonly string $status, public readonly array $records = [], public readonly ?string $error = null) {}

    public static function found(array $records): self
    {
        return $records ? new self(self::FOUND, array_values($records)) : new self(self::NOT_FOUND);
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND);
    }

    public static function error(string $error): self
    {
        return new self(self::ERROR, [], $error);
    }

    public function failed(): bool
    {
        return $this->status === self::ERROR;
    }

    /** @return list<string> TXT strings */
    public function txt(): array
    {
        return array_values(array_filter(array_map(fn ($r) => $r['txt'] ?? null, $this->records), 'is_string'));
    }
}
