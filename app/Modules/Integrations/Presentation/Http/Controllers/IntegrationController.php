<?php

namespace App\Modules\Integrations\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Integrations\Application\BudgetService;
use App\Modules\Integrations\Application\IntegrationStatusService;
use App\Modules\Integrations\Domain\Models\IntegrationLog;
use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeClient;
use App\Modules\Integrations\Infrastructure\Smtp\SmtpConnectionTester;
use App\Modules\Integrations\Presentation\Http\Requests\SaveBudgetRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function index(IntegrationStatusService $status): Response
    {
        Gate::authorize('integrations.manage');

        return Inertia::render('Integrations/Index', [
            'integrations' => $status->all(),
            'costs' => $status->costs(),
            'canManageCosts' => Gate::allows('costs.manage'),
            'budgetScopes' => SaveBudgetRequest::scopes(),
            'recentLogs' => IntegrationLog::query()->latest('created_at')->limit(50)->get()->map(fn (IntegrationLog $l) => [
                'id' => $l->id, 'provider' => $l->provider, 'operation' => $l->operation, 'method' => $l->method, 'endpoint' => $l->endpoint,
                'status_code' => $l->status_code, 'success' => $l->success, 'attempt' => $l->attempt, 'duration_ms' => $l->duration_ms,
                'error_type' => $l->error_type, 'error_message' => $l->error_message, 'created_at' => $l->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function test(Request $request, string $provider, ClaudeClient $claude, SmtpConnectionTester $smtp, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('integrations.manage');
        $result = match ($provider) {
            'anthropic' => $claude->ping(),
            'smtp' => $smtp->test(),
            default => abort(404),
        };
        $audit->record('integration.tested', 'integration', null, [], ['provider' => $provider, 'ok' => $result['ok']]);

        return $result['ok'] ? ApiResponse::success($result, $result['message']) : ApiResponse::error($result['message'], 422, 'integration_test_failed');
    }

    public function saveBudget(SaveBudgetRequest $request, string $scope, BudgetService $budgets, IntegrationStatusService $status): JsonResponse
    {
        abort_unless(in_array($scope, SaveBudgetRequest::scopes(), true), 404);
        $budgets->save($scope, $request->validated());

        return ApiResponse::success($status->costs(), __('Budget saved.'));
    }
}
