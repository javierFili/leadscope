<?php

namespace App\Modules\Core\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Domain\Models\ActivityLog;
use App\Modules\Core\Domain\Models\AuditLog;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Integrations\Domain\Models\IntegrationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Recent activity feed and the administrators' errors / failed jobs console. */
class SystemController extends Controller
{
    public function activityPage(): Response
    {
        Gate::authorize('activity.view');

        return Inertia::render('Activity/Index', [
            'modules' => ActivityLog::query()->distinct()->orderBy('module')->pluck('module'),
        ]);
    }

    public function activity(Request $request): JsonResponse
    {
        Gate::authorize('activity.view');
        $v = $request->validate(['module' => ['nullable', 'string', 'max:40'], 'level' => ['nullable', 'in:info,warning,error'], 'search' => ['nullable', 'string', 'max:120']]);
        $page = ActivityLog::query()->with('user:id,name')
            ->when($v['module'] ?? null, fn ($q, $m) => $q->where('module', $m))
            ->when($v['level'] ?? null, fn ($q, $l) => $q->where('level', $l))
            ->when($v['search'] ?? null, fn ($q, $s) => $q->where('description', 'like', "%{$s}%"))
            ->latest('created_at')->paginate(30);
        $companies = DB::table('companies')->whereIn('id', $page->pluck('company_id')->filter())->get(['id', 'uuid', 'name'])->keyBy('id');

        return ApiResponse::success($page->getCollection()->map(fn ($a) => [
            'id' => $a->id, 'module' => $a->module, 'action' => $a->action, 'level' => $a->level, 'description' => $a->displayDescription(),
            'user' => $a->user?->name, 'correlation_id' => $a->correlation_id, 'created_at' => $a->created_at?->toIso8601String(),
            'company' => isset($companies[$a->company_id]) ? ['uuid' => $companies[$a->company_id]->uuid, 'name' => $companies[$a->company_id]->name] : null,
        ]), meta: ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]);
    }

    public function errorsPage(): Response
    {
        Gate::authorize('system.errors');

        return Inertia::render('System/Errors', [
            'failedJobs' => DB::table('failed_jobs')->latest('failed_at')->limit(50)->get()->map(fn ($j) => [
                'uuid' => $j->uuid, 'queue' => $j->queue, 'connection' => $j->connection,
                'job' => json_decode($j->payload, true)['displayName'] ?? 'unknown',
                'exception' => Str::limit(strtok((string) $j->exception, "\n"), 300), 'failed_at' => $j->failed_at,
            ]),
            'failedProcesses' => TrackedProcess::query()->where('status', 'failed')->latest('updated_at')->limit(30)->get()
                ->map(fn ($p) => ['uuid' => $p->uuid, 'module' => $p->module, 'label' => $p->displayLabel(), 'error' => $p->error_message, 'correlation_id' => $p->correlation_id, 'finished_at' => $p->finished_at?->toIso8601String()]),
            'integrationErrors' => IntegrationLog::query()->where('success', false)->where('created_at', '>=', now()->subDays(7))->latest('created_at')->limit(50)->get()
                ->map(fn ($l) => $l->only(['id', 'provider', 'operation', 'status_code', 'error_type', 'error_message', 'attempt', 'correlation_id']) + ['created_at' => $l->created_at?->toIso8601String()]),
            'pendingJobs' => DB::table('jobs')->selectRaw('queue, COUNT(*) as total, MIN(created_at) as oldest')->groupBy('queue')->get(),
            'auditLogs' => AuditLog::query()->with('user:id,name')->latest('created_at')->limit(30)->get()
                ->map(fn ($a) => ['action' => $a->action, 'type' => $a->auditable_type, 'user' => $a->user?->name, 'ip' => $a->ip_address, 'created_at' => $a->created_at?->toIso8601String()]),
        ]);
    }

    public function retryFailedJob(string $uuid): JsonResponse
    {
        Gate::authorize('system.errors');
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return ApiResponse::success(null, 'Job pushed back to its queue.');
    }

    public function forgetFailedJob(string $uuid): JsonResponse
    {
        Gate::authorize('system.errors');
        DB::table('failed_jobs')->where('uuid', $uuid)->delete();

        return ApiResponse::success(null, 'Failed job removed.');
    }
}
