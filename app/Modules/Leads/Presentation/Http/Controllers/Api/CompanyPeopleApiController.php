<?php

namespace App\Modules\Leads\Presentation\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Application\Services\ContactClassifier;
use App\Modules\Leads\Application\Services\PeopleService;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** People of a company and their channels (LeadScope 2.0, phase 3). */
class CompanyPeopleApiController extends Controller
{
    public function __construct(private readonly PeopleService $people) {}

    public function index(Company $company): JsonResponse
    {
        $this->authorize('view', $company);
        $people = $company->people()->with('contacts')->get();

        return ApiResponse::success([
            'people' => $people->map(fn (CompanyPerson $p) => $this->present($p)),
            'channels' => $company->contacts()->whereNull('company_person_id')->get()->map(fn ($c) => $this->contact($c)),
            'roles' => collect(config('contact_intelligence.roles'))->map(fn ($r, $code) => ['code' => $code, 'label' => $r['label']])->values(),
            'origins' => ContactClassifier::ORIGINS,
        ]);
    }

    private function rules(bool $creating): array
    {
        return [
            'full_name' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'],
            'first_name' => ['nullable', 'string', 'max:80'], 'last_name' => ['nullable', 'string', 'max:80'],
            'job_title' => ['nullable', 'string', 'max:160'], 'role_code' => ['nullable', Rule::in(array_keys((array) config('contact_intelligence.roles')))],
            'department' => ['nullable', 'string', 'max:60'], 'seniority' => ['nullable', Rule::in((array) config('contact_intelligence.seniorities'))],
            'profile_url' => ['nullable', 'url:https', 'max:500'],
            'origin' => [$creating ? 'required' : 'prohibited', Rule::in(['published_official', 'provider_authorized', 'manual', 'inbound'])],
            'source' => [$creating ? 'nullable' : 'prohibited', 'string', 'max:40'],
            'source_reference' => [$creating ? 'nullable' : 'prohibited', 'string', 'max:500'],
            'contact_restriction' => ['nullable', Rule::in(['none', 'do_not_contact', 'opted_out', 'pending_review'])],
        ];
    }

    public function store(Request $request, Company $company): JsonResponse
    {
        $this->authorize('manageContacts', $company);

        return ApiResponse::success($this->present($this->people->create($company, $request->validate($this->rules(true)))), 'Person added.', 201);
    }

    public function update(Request $request, Company $company, CompanyPerson $person): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        abort_unless($person->company_id === $company->id, 404);

        return ApiResponse::success($this->present($this->people->update($person, $request->validate($this->rules(false)))), 'Person updated.');
    }

    public function destroy(Company $company, CompanyPerson $person): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        abort_unless($person->company_id === $company->id, 404);
        $this->people->remove($person);

        return ApiResponse::success(null, 'Person removed with their personal data.');
    }

    public function storeChannel(Request $request, Company $company, CompanyPerson $person): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        abort_unless($person->company_id === $company->id, 404);
        $v = $request->validate(['type' => ['required', Rule::in([ContactType::Email->value, ContactType::Phone->value])], 'value' => ['required', 'string', 'max:255'], 'source_reference' => ['nullable', 'string', 'max:500']]);
        if ($v['type'] === 'email') {
            $request->validate(['value' => ['email']]);
        }

        return ApiResponse::success($this->contact($this->people->addChannel($person, ContactType::from($v['type']), $v['value'], $v['source_reference'] ?? null)), 'Contact added.', 201);
    }

    private function present(CompanyPerson $p): array
    {
        return $p->only(['uuid', 'full_name', 'first_name', 'last_name', 'job_title', 'role_code', 'department', 'seniority', 'profile_url', 'origin', 'source', 'source_reference', 'contact_restriction']) + [
            'obtained_at' => $p->obtained_at?->toIso8601String(), 'expires_at' => $p->expires_at?->toIso8601String(), 'verified_at' => $p->verified_at?->toIso8601String(),
            'contacts' => $p->relationLoaded('contacts') ? $p->contacts->map(fn ($c) => $this->contact($c)) : [],
        ];
    }

    private function contact($c): array
    {
        return ['id' => $c->id, 'type' => $c->type->value, 'value' => $c->value, 'source' => $c->source, 'source_reference' => $c->source_reference, 'origin' => $c->origin,
            'verification_status' => $c->verification_status, 'verification_method' => $c->verification_method, 'subject_type' => $c->subject_type,
            'obtained_at' => $c->obtained_at?->toIso8601String(), 'expires_at' => $c->expires_at?->toIso8601String(), 'is_primary' => $c->is_primary];
    }
}
