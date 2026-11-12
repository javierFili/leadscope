<?php

namespace App\Modules\Leads\Domain\DTOs;

use App\Modules\Core\Support\Translatable;
use App\Modules\Leads\Domain\Enums\MatchClassification;
use App\Modules\Leads\Domain\Models\Company;

final class DuplicateMatch
{
    /** @param list<array{t: string, p: array}> $reasons English templates (Translatable) */
    public function __construct(
        public readonly MatchClassification $classification,
        public readonly ?Company $company = null,
        public readonly int $score = 0,
        public readonly array $reasons = [],
    ) {}

    /** @return list<string> reasons translated into $locale (default: current locale) */
    public function reasonTexts(?string $locale = null): array
    {
        return Translatable::render($this->reasons, $locale);
    }

    public static function none(): self
    {
        return new self(MatchClassification::DifferentCompany);
    }
}
