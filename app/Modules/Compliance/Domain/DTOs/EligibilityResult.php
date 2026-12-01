<?php

namespace App\Modules\Compliance\Domain\DTOs;

use App\Modules\Compliance\Domain\Enums\EligibilityStatus;

final class EligibilityResult
{
    /**
     * @param  list<array{key: string, label: string, passed: bool, detail: ?string}>  $checks
     * @param  list<string>  $reasons  why it is not eligible
     */
    public function __construct(
        public readonly EligibilityStatus $status,
        public readonly array $checks,
        public readonly array $reasons = [],
        public readonly ?string $legalBasis = null,
        // Contactability rule applied (audit) and what the message must include/respect (source notice, prefix, hours…).
        public readonly ?array $rule = null,
        public readonly array $requirements = [],
    ) {}

    public function eligible(): bool
    {
        return $this->status === EligibilityStatus::Eligible;
    }

    /** Same as toArray() with labels, fixed details and reasons translated into the current locale. */
    public static function translate(?array $data): ?array
    {
        if (! $data) {
            return $data;
        }
        $data['checks'] = array_map(fn ($c) => ['label' => __($c['label']), 'detail' => $c['detail'] !== null ? __($c['detail']) : null] + $c, $data['checks'] ?? []);
        $data['reasons'] = array_map(fn ($r) => __($r), $data['reasons'] ?? []);

        return $data;
    }

    public function toArray(): array
    {
        return ['status' => $this->status->value, 'eligible' => $this->eligible(), 'legal_basis' => $this->legalBasis, 'checks' => $this->checks, 'reasons' => $this->reasons, 'rule' => $this->rule, 'requirements' => $this->requirements];
    }
}
