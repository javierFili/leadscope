<?php

namespace App\Modules\CompanyIntelligence\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CompanyIntelligence\Application\FactRecorder;
use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyFactController extends Controller
{
    public function __construct(private readonly FactRecorder $facts) {}

    public function index(Request $request, Company $company): JsonResponse
    {
        $this->authorize('view', $company);
        $facts = CompanyFact::query()->with('creator:id,name')->where('company_id', $company->id)
            ->when(! $request->boolean('history'), fn ($q) => $q->current())
            ->orderBy('key')->orderByDesc('is_current')->orderByDesc('confidence')->limit(300)->get();

        return ApiResponse::success([
            'facts' => $facts->map(fn (CompanyFact $f) => [
                'id' => $f->id, 'key' => $f->key, 'label' => config("intelligence.keys.{$f->key}.label", $f->key), 'value' => $f->value, 'subject' => $f->subject,
                'fact_type' => $f->fact_type->value, 'confidence' => $f->confidence, 'source_type' => $f->source_type, 'source_reference' => $f->source_reference,
                'evidence' => $f->evidence, 'observed_at' => $f->observed_at?->toIso8601String(), 'expires_at' => $f->expires_at?->toIso8601String(),
                'is_current' => $f->is_current && (! $f->expires_at || $f->expires_at->isFuture()), 'produced_by' => $f->produced_by, 'created_by' => $f->creator?->name,
            ]),
            'keys' => collect(config('intelligence.keys'))->map(fn ($k, $code) => ['code' => $code, 'label' => $k['label'], 'multi' => $k['multi']])->values(),
            'size_bands' => array_keys((array) config('intelligence.size_bands')),
        ]);
    }

    /** A person records what they know, with its source (always a "fact" from source "manual", or an explicit "unknown"). */
    public function store(Request $request, Company $company): JsonResponse
    {
        $this->authorize('update', $company);
        $v = $request->validate([
            'key' => ['required', Rule::in(array_keys((array) config('intelligence.keys')))],
            'value' => ['nullable', 'array'], 'subject' => ['nullable', 'string', 'max:120'],
            'fact_type' => ['nullable', Rule::in([FactType::Fact->value, FactType::Unknown->value])],
            'source_reference' => ['required', 'string', 'max:500'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $fact = $this->facts->record($company->id, $v['key'], $v['value'] ?? null, FactType::from($v['fact_type'] ?? 'fact'), 1.0, 'manual', 'manual',
            $v['source_reference'], array_filter(['note' => $v['note'] ?? null]), $v['subject'] ?? null);

        return ApiResponse::success($fact, 'Fact recorded.', 201);
    }

    public function retire(Company $company, CompanyFact $fact): JsonResponse
    {
        $this->authorize('update', $company);
        abort_unless($fact->company_id === $company->id, 404);
        $this->facts->retire($fact);

        return ApiResponse::success(null, 'Fact retired.');
    }
}
