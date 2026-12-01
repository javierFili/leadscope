<?php

namespace App\Modules\Discovery\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Core\Support\Translatable;
use App\Modules\Discovery\Application\Services\CityDirectory;
use App\Modules\Discovery\Application\Services\DiscoveryProgressService;
use App\Modules\Discovery\Application\Services\DiscoveryProviderRegistry;
use App\Modules\Discovery\Application\Services\DiscoveryService;
use App\Modules\Discovery\Application\Services\SectorDirectory;
use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\Models\DiscoveryResultItem;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use App\Modules\Discovery\Presentation\Http\Requests\StartDiscoveryRequest;
use App\Modules\Integrations\Application\UsageRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DiscoveryController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('discovery.view');

        return Inertia::render('Discovery/Index');
    }

    public function show(DiscoveryRun $run): Response
    {
        Gate::authorize('discovery.view');

        return Inertia::render('Discovery/Show', ['runUuid' => $run->uuid, 'label' => $run->label]);
    }

    public function benchmark(DiscoveryProviderRegistry $registry): Response
    {
        Gate::authorize('discovery.view');

        return Inertia::render('Discovery/Benchmark', ['providers' => $registry->describe()]);
    }

    public function cities(Request $request, CityDirectory $cities): JsonResponse
    {
        Gate::authorize('discovery.view');
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'q' => ['nullable', 'string', 'max:80'],
            'region' => ['nullable', 'string', 'max:120'],
        ]);

        return ApiResponse::success($cities->search($data['country'], $data['q'] ?? null, 20, $data['region'] ?? null));
    }

    /** Regions (departments/states) of a country with seeded cities. */
    public function regions(Request $request, CityDirectory $cities): JsonResponse
    {
        Gate::authorize('discovery.view');

        return ApiResponse::success($cities->regions($request->validate(['country' => ['required', 'string', 'size:2']])['country']));
    }

    public function options(DiscoveryProviderRegistry $registry, UsageRecorder $usage, CityDirectory $cities, SectorDirectory $sectors): JsonResponse
    {
        Gate::authorize('discovery.view');
        $active = (string) settings('discovery.active_provider', config('discovery.default_provider'));

        return ApiResponse::success([
            'countries' => array_map(fn ($l) => __($l), config('discovery.countries')),
            'categories' => array_map(fn ($l) => __($l), config('discovery.categories')),
            'sectors' => $sectors->tree(),
            'languages' => array_map(fn ($l) => __($l), config('discovery.languages')),
            'country_languages' => config('discovery.country_languages'),
            'max_results_limit' => (int) config('discovery.max_results_limit'),
            'max_radius_meters' => (int) config('discovery.max_radius_meters'),
            'default_radius_meters' => config('discovery.default_radius_meters'),
            'countries_with_cities' => $cities->countriesWithCities(),
            'providers' => $registry->describe(),
            'active_provider' => $active,
            'defaults' => [
                'country' => settings('general.default_country', 'BO'),
                'city' => settings('discovery.default_city', 'Santa Cruz de la Sierra'),
                'category' => settings('discovery.default_category', 'restaurant'),
                'language' => settings('discovery.default_language') ?: DiscoveryCriteria::languageFor((string) settings('general.default_country', 'BO')),
                'max_results' => (int) settings('discovery.default_max_results', 40),
            ],
            'usage' => [
                'month_requests' => $usage->monthlyQuantity($active),
                'monthly_limit' => (int) settings('discovery.monthly_request_limit', 0),
            ],
        ]);
    }

    public function store(StartDiscoveryRequest $request, DiscoveryService $service, SectorDirectory $sectors): JsonResponse
    {
        $data = $request->validated();
        $data = $sectors->applyToSearch($data, (string) ($data['language'] ?? DiscoveryCriteria::languageFor((string) $data['country'])));
        $run = $service->start(DiscoveryCriteria::fromArray($data), $data['provider'] ?? null);

        return ApiResponse::success(['uuid' => $run->uuid, 'label' => $run->label], 'Discovery queued. Results will appear as the job progresses.', 202);
    }

    public function list(Request $request): JsonResponse
    {
        Gate::authorize('discovery.view');
        $runs = DiscoveryRun::query()->with('user:id,name')->latest()->paginate(20);
        $processes = TrackedProcess::query()->whereIn('id', $runs->pluck('tracked_process_id')->filter())->get()->keyBy('id');

        return ApiResponse::success($runs->getCollection()->map(fn (DiscoveryRun $r) => $this->runPayload($r, $processes[$r->tracked_process_id] ?? null)), meta: [
            'current_page' => $runs->currentPage(), 'last_page' => $runs->lastPage(), 'total' => $runs->total(), 'from' => $runs->firstItem(), 'to' => $runs->lastItem(),
        ]);
    }

    /** Searches still in progress (top-bar indicator, polled while something is running). */
    public function active(DiscoveryProgressService $progress): JsonResponse
    {
        Gate::authorize('discovery.view');

        return ApiResponse::success($progress->active());
    }

    public function details(DiscoveryRun $run): JsonResponse
    {
        Gate::authorize('discovery.view');
        $run->load(['user:id,name', 'queries']);

        return ApiResponse::success($this->runPayload($run, TrackedProcess::find($run->tracked_process_id)) + [
            'queries' => $run->queries->map(fn ($q) => [
                'operation' => $q->operation, 'request' => $q->request, 'page' => $q->page_number, 'results' => $q->results_count,
                'success' => $q->success, 'error' => $q->error_message, 'duration_ms' => $q->duration_ms, 'created_at' => $q->created_at?->toIso8601String(),
            ]),
            'results' => $run->results()->with(['company:id,uuid,name', 'matchedCompany:id,uuid,name,formatted_address'])->orderByRaw("action = 'pending_review' desc")->orderBy('id')->get()->map(fn (DiscoveryResultItem $i) => [
                'id' => $i->id, 'external_id' => $i->external_id, 'name' => $i->name, 'address' => $i->address,
                'action' => $i->action, 'skip_reason' => $i->skip_reason, 'match_classification' => $i->match_classification,
                'match_score' => $i->match_score, 'match_reasons' => Translatable::render($i->match_reasons ?? []), 'candidate_available' => $i->candidate !== null,
                'company' => $i->company?->only(['uuid', 'name']),
                'matched_company' => $i->matchedCompany?->only(['uuid', 'name', 'formatted_address']),
                'resolved_at' => $i->resolved_at?->toIso8601String(),
            ]),
        ]);
    }

    public function resolve(Request $request, DiscoveryResultItem $item, DiscoveryService $service): JsonResponse
    {
        Gate::authorize('discovery.run');
        $decision = $request->validate(['decision' => ['required', Rule::in(['create', 'link', 'ignore'])]])['decision'];
        $item = $service->resolve($item, $decision);

        return ApiResponse::success(['action' => $item->action, 'company' => $item->company?->only(['uuid', 'name'])], 'Result resolved.');
    }

    private function runPayload(DiscoveryRun $r, ?TrackedProcess $process): array
    {
        return [
            'uuid' => $r->uuid, 'label' => $r->criteria()->label(), 'provider' => $r->provider, 'status' => $r->status->value, 'criteria' => $r->criteria,
            'max_results' => $r->max_results, 'results_found' => $r->results_found, 'companies_created' => $r->companies_created,
            'companies_updated' => $r->companies_updated, 'pending_review' => $r->pending_review, 'skipped' => $r->skipped,
            'requests_made' => $r->requests_made, 'error_message' => $r->error_message, 'user' => $r->user?->name,
            'progress' => $process ? ['current' => $process->progress_current, 'total' => $process->progress_total, 'percent' => $process->progressPercent()] : null,
            // Plain-language stage incl. the analysis of the new companies (only for recent runs; old ones are done).
            'pipeline' => ! $r->finished_at || $r->finished_at->gt(now()->subHours(6)) ? app(DiscoveryProgressService::class)->forRun($r, $process) : null,
            'created_at' => $r->created_at?->toIso8601String(), 'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }
}
