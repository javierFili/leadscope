<?php

namespace App\Modules\Leads\Domain\DTOs;

use App\Modules\Leads\Domain\Models\Company;

final class UpsertResult
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const PENDING_REVIEW = 'pending_review';

    public function __construct(
        public readonly string $action,
        public readonly DuplicateMatch $match,
        public readonly ?Company $company = null,
    ) {}
}
