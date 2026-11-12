<?php

namespace App\Modules\Dashboard\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Dashboard\Application\DashboardMetrics;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function page(): Response
    {
        return Inertia::render('Dashboard/Index', [
            'cities' => Company::query()->whereNotNull('city')->distinct()->orderBy('city')->limit(100)->pluck('city'),
        ]);
    }

    public function metrics(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $v = $request->validate(['days' => ['nullable', Rule::in([7, 30, 90, 365])], 'city' => ['nullable', 'string', 'max:120']]);

        return ApiResponse::success($metrics->build((int) ($v['days'] ?? 30), $v['city'] ?? null) + [
            'recent_activity' => $request->user()->hasPermission('activity.view') ? $metrics->recentActivity() : [],
        ]);
    }

    public function processes(DashboardMetrics $metrics): JsonResponse
    {
        return ApiResponse::success($metrics->processes());
    }
}
