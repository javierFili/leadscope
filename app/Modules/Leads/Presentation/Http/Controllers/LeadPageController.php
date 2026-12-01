<?php

namespace App\Modules\Leads\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leads\Application\Services\CompanyQuery;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Presentation\Http\Requests\CompanyIndexRequest;
use App\Modules\Leads\Presentation\Http\Resources\CompanyDetailResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadPageController extends Controller
{
    public function index(Request $request, CompanyQuery $query, string $preset = 'all'): Response
    {
        $this->authorize('viewAny', Company::class);

        return Inertia::render('Leads/Index', [
            'preset' => $preset,
            'initialFilters' => (object) $request->only(['search', 'country', 'city', 'area', 'business_category', 'commercial_status', 'opportunity', 'contact', 'has_website', 'source', 'sort', 'direction',
                'sector', 'size_band', 'min_locations', 'lead_category', 'lead_score_min', 'technology', 'signal', 'service', 'email_type']),
            'filterOptions' => $query->filterOptions(),
            'presetCounts' => $query->presetCounts($request->user()),
            'statuses' => CommercialStatus::options(),
            'categories' => array_map(fn ($l) => __($l), config('discovery.categories')),
        ]);
    }

    public function show(Request $request, Company $company): Response
    {
        $this->authorize('view', $company);
        $company->load(['contacts', 'sources', 'assignee', 'locations', 'group']);

        return Inertia::render('Leads/Show', [
            'company' => (new CompanyDetailResource($company))->resolve($request),
            'statuses' => CommercialStatus::options(),
            'tab' => $request->query('tab', 'overview'),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Company::class);

        return Inertia::render('Leads/Form', [
            'company' => null,
            'categories' => array_map(fn ($l) => __($l), config('discovery.categories')),
            'countries' => array_map(fn ($l) => __($l), config('discovery.countries')),
        ]);
    }

    public function edit(Request $request, Company $company): Response
    {
        $this->authorize('update', $company);

        return Inertia::render('Leads/Form', [
            'company' => (new CompanyDetailResource($company->load(['contacts', 'sources', 'locations', 'group'])))->resolve($request),
            'categories' => array_map(fn ($l) => __($l), config('discovery.categories')),
            'countries' => array_map(fn ($l) => __($l), config('discovery.countries')),
        ]);
    }

    public function export(CompanyIndexRequest $request, CompanyQuery $query): StreamedResponse
    {
        $builder = $query->build($request->validated() + ['preset' => $request->input('preset', 'all')], $request->user());
        $filename = 'leads-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($builder) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Category', 'Website', 'Phone', 'Email', 'Address', 'City', 'Area', 'Country', 'Website score', 'Opportunity score', 'Commercial status', 'Last analyzed']);
            $builder->chunk(500, function ($companies) use ($out) {
                foreach ($companies as $c) {
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, [
                        $c->name, $c->business_category, $c->website, $c->phone, $c->email, $c->formatted_address, $c->city, $c->area, $c->country,
                        $c->website_score, $c->opportunity_score, $c->commercial_status?->value, $c->last_analyzed_at?->toDateTimeString(),
                    ]));
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
