<?php

namespace App\Modules\Compliance\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Application\ComplianceService;
use App\Modules\Compliance\Domain\Contracts\CommunicationEligibilityInterface;
use App\Modules\Compliance\Domain\DTOs\CommunicationContext;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;
use App\Modules\Compliance\Domain\Models\ConsentRecord;
use App\Modules\Compliance\Domain\Models\LegalReview;
use App\Modules\Compliance\Domain\Models\OptOutRecord;
use App\Modules\Compliance\Domain\Models\SuppressionEntry;
use App\Modules\Core\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ComplianceController extends Controller
{
    public function __construct(private readonly ComplianceService $service) {}

    public function page(): Response
    {
        Gate::authorize('compliance.view');

        return Inertia::render('Compliance/Index', [
            'purposes' => array_map(fn ($l) => __($l), config('compliance.purposes')),
            'legalBases' => array_map(fn ($l) => __($l), config('compliance.legal_bases')),
            'requireReviewWithConsent' => (bool) config('compliance.require_legal_review_with_consent'),
            'countries' => config('discovery.countries'),
        ]);
    }

    public function check(Request $request, CommunicationEligibilityInterface $eligibility): JsonResponse
    {
        Gate::authorize('compliance.view');
        $v = $request->validate([
            'email' => ['nullable', 'email', 'required_without_all:phone,profile_url'], 'phone' => ['nullable', 'string', 'max:40'], 'profile_url' => ['nullable', 'url', 'max:500'],
            'company_id' => ['nullable', 'integer'], 'source' => ['nullable', 'string', 'max:255'], 'country' => ['nullable', 'string', 'size:2'],
            'channel' => ['nullable', 'in:email,phone,whatsapp,linkedin_manual,sms'],
        ]);

        return ApiResponse::success(EligibilityResult::translate($eligibility->evaluate(new CommunicationContext($v['email'] ?? null, $v['company_id'] ?? null, contactSource: $v['source'] ?? 'manual check',
            channel: $v['channel'] ?? 'email', countryCode: $v['country'] ?? null, phone: $v['phone'] ?? null, profileUrl: $v['profile_url'] ?? null))->toArray()));
    }

    public function records(Request $request, string $kind): JsonResponse
    {
        Gate::authorize('compliance.view');
        $search = $request->string('search')->trim()->toString();
        $query = match ($kind) {
            'consents' => ConsentRecord::query(),
            'reviews' => LegalReview::query(),
            'suppressions' => SuppressionEntry::query(),
            'opt-outs' => OptOutRecord::query(),
            default => abort(404),
        };
        $items = $query->with('actor:id,name')->when($search, fn ($q) => $q->where('email', 'like', "%{$search}%"))->latest('id')->paginate(25);

        return ApiResponse::success($items->getCollection()->map(fn ($r) => $r->toArray() + ['actor' => $r->actor?->name]), meta: [
            'current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total(), 'from' => $items->firstItem(), 'to' => $items->lastItem(),
        ]);
    }

    public function storeConsent(Request $request): JsonResponse
    {
        Gate::authorize('compliance.manage');
        $v = $request->validate([
            'email' => ['required', 'email'], 'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'purpose' => ['required', Rule::in(array_keys(config('compliance.purposes')))],
            'source' => ['required', 'string', 'max:255'], 'obtained_at' => ['required', 'date', 'before_or_equal:now'],
            'evidence' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        return ApiResponse::success($this->service->recordConsent($v), 'Consent recorded.', 201);
    }

    public function revokeConsent(Request $request, ConsentRecord $consent): JsonResponse
    {
        Gate::authorize('compliance.manage');

        return ApiResponse::success($this->service->revokeConsent($consent, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']), 'Consent revoked.');
    }

    public function storeReview(Request $request): JsonResponse
    {
        Gate::authorize('compliance.manage');
        $v = $request->validate([
            'email' => ['nullable', 'email', 'required_without:company_id'], 'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'purpose' => ['required', Rule::in(array_keys(config('compliance.purposes')))],
            'outcome' => ['required', Rule::in(['approved', 'rejected'])],
            'legal_basis' => ['nullable', Rule::in(array_keys(config('compliance.legal_bases')))],
            'notes' => ['required', 'string', 'min:10', 'max:5000'], 'valid_until' => ['nullable', 'date', 'after:today'],
        ]);

        return ApiResponse::success($this->service->recordLegalReview($v), 'Legal review recorded.', 201);
    }

    public function storeSuppression(Request $request): JsonResponse
    {
        Gate::authorize('compliance.manage');
        $v = $request->validate([
            'email' => ['nullable', 'email', 'required_without_all:domain,phone,profile_url'], 'domain' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]{6,40}$/'], 'profile_url' => ['nullable', 'url', 'max:500'],
            'country' => ['nullable', 'string', 'size:2'], 'channel' => ['nullable', 'in:email,phone,whatsapp,linkedin_manual,sms'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return ApiResponse::success($this->service->suppress($v['email'] ?? null, $v['domain'] ?? null, $v['reason'], 'manual', $v['phone'] ?? null, $v['profile_url'] ?? null, $v['channel'] ?? null, $v['country'] ?? null), 'Added to suppression list.', 201);
    }

    public function liftSuppression(Request $request, SuppressionEntry $entry): JsonResponse
    {
        Gate::authorize('compliance.manage');

        return ApiResponse::success($this->service->liftSuppression($entry, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']), 'Suppression lifted.');
    }

    public function storeOptOut(Request $request): JsonResponse
    {
        Gate::authorize('compliance.manage');
        $v = $request->validate(['email' => ['required', 'email'], 'company_id' => ['nullable', 'integer'], 'notes' => ['nullable', 'string', 'max:2000']]);

        return ApiResponse::success($this->service->recordOptOut($v['email'], 'manual', $v['company_id'] ?? null, $v['notes'] ?? null), 'Opt-out recorded.', 201);
    }
}
