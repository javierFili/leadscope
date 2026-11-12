<?php

namespace App\Modules\Reports\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Reports\Application\ReportService;
use App\Modules\Reports\Domain\Models\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function page(): Response
    {
        Gate::authorize('reports.view');

        return Inertia::render('Reports/Index', ['types' => array_map(fn ($l) => __($l), Report::TYPES)]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('reports.view');
        $v = $request->validate(['type' => ['nullable', Rule::in(array_keys(Report::TYPES))], 'search' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'string', 'max:20']]);
        $page = Report::query()->with(['company:id,uuid,name', 'latestVersion:id,report_id,version,file_size,generated_at'])
            ->when($v['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($v['search'] ?? null, fn ($q, $s) => $q->whereHas('company', fn ($c) => $c->where('name', 'like', "%{$s}%")))
            ->latest('updated_at')->paginate(20);

        return ApiResponse::success($page->getCollection()->map(fn ($r) => $this->payload($r)), meta: [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
        ]);
    }

    public function forCompany(Company $company): JsonResponse
    {
        Gate::authorize('reports.view');

        return ApiResponse::success(Report::query()->where('company_id', $company->id)->with(['company:id,uuid,name', 'versions:id,report_id,version,file_size,generated_at,website_analysis_id'])->latest('updated_at')->get()
            ->map(fn ($r) => $this->payload($r, true)));
    }

    public function store(Request $request, Company $company, ReportService $service): JsonResponse
    {
        Gate::authorize('reports.generate');
        $v = $request->validate(['type' => ['required', Rule::in(array_keys(Report::TYPES))], 'language' => ['nullable', Rule::in(['it', 'en', 'es'])]]);
        $report = $service->request($company, $v['type'], $v['language'] ?? null);

        return ApiResponse::success($this->payload($report->load('company')), 'Report generation queued.', 202);
    }

    public function show(Report $report): JsonResponse
    {
        Gate::authorize('reports.view');

        return ApiResponse::success($this->payload($report->load(['company:id,uuid,name', 'versions']), true));
    }

    public function download(Request $request, Report $report, ActivityLogger $activity): StreamedResponse
    {
        Gate::authorize('reports.view');
        $number = (int) $request->query('version', $report->current_version);
        $version = $report->versions()->where('version', $number)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($version->file_path), 404, 'File not found');
        $activity->log('Reports', 'report.downloaded', ':type — :name v:version downloaded', 'report', $report->id, $report->company_id, replace: ['type' => ['t' => Report::TYPES[$report->type] ?? $report->type], 'name' => $report->company?->name, 'version' => $number]);

        return Storage::disk('local')->download($version->file_path, $version->filename(), [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function payload(Report $r, bool $versions = false): array
    {
        return [
            'uuid' => $r->uuid, 'type' => $r->type, 'type_label' => __(Report::TYPES[$r->type] ?? $r->type), 'title' => __(':type — :name', ['type' => __(Report::TYPES[$r->type] ?? $r->type), 'name' => $r->company?->name]),
            'language' => $r->language, 'status' => $r->status, 'current_version' => $r->current_version, 'error_message' => $r->error_message,
            'company' => $r->company?->only(['uuid', 'name']),
            'latest' => $r->relationLoaded('latestVersion') && $r->latestVersion ? $r->latestVersion->only(['version', 'file_size']) + ['generated_at' => $r->latestVersion->generated_at?->toIso8601String()] : null,
            'versions' => $versions ? $r->versions->map(fn ($v) => ['version' => $v->version, 'file_size' => $v->file_size, 'generated_at' => $v->generated_at?->toIso8601String()]) : null,
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }
}
