<?php

namespace App\Modules\Outreach\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Outreach\Application\TemplateService;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TemplateController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('templates.view');

        return ApiResponse::success(EmailTemplate::query()->with('versions')->orderBy('name')->get()->map(fn ($t) => $t->only(['uuid', 'name', 'language', 'category', 'subject', 'body_html', 'active', 'version']) + [
            'updated_at' => $t->updated_at?->toIso8601String(),
            'versions' => $t->versions->map(fn ($v) => ['version' => $v->version, 'subject' => $v->subject, 'created_at' => $v->created_at?->toIso8601String()]),
        ]));
    }

    public function store(Request $request, TemplateService $service): JsonResponse
    {
        Gate::authorize('templates.manage');

        return ApiResponse::success($service->create($this->validated($request)), 'Template created.', 201);
    }

    public function update(Request $request, EmailTemplate $template, TemplateService $service): JsonResponse
    {
        Gate::authorize('templates.manage');

        return ApiResponse::success($service->update($template, $this->validated($request, true)), 'Template saved.');
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:120'],
            'language' => [$req, Rule::in(array_keys(config('outreach.languages')))],
            'category' => [$req, Rule::in(['first_contact', 'follow_up', 'report_delivery', 'other'])],
            'subject' => [$req, 'string', 'max:255'],
            'body_html' => [$req, 'string', 'max:100000'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
