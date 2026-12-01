<?php

namespace App\Modules\CompanyIntelligence\Application;

use App\Modules\CompanyIntelligence\Domain\Contracts\CompanyFactReader;
use App\Modules\CompanyIntelligence\Domain\DTOs\FactView;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;

class EloquentCompanyFactReader implements CompanyFactReader
{
    public function current(int $companyId, ?array $keys = null): array
    {
        return CompanyFact::query()->current()->where('company_id', $companyId)->when($keys, fn ($q) => $q->whereIn('key', $keys))
            ->orderBy('key')->orderByDesc('confidence')->get()
            ->map(fn (CompanyFact $f) => new FactView($f->key, $f->value ?? [], $f->fact_type->value, $f->confidence, $f->source_type, $f->source_reference, $f->evidence ?? [], $f->observed_at, $f->subject))
            ->all();
    }
}
