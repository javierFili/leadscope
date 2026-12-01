<?php

namespace App\Modules\Crm\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Crm\Application\ProposalService;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\Proposal;
use App\Modules\Settings\Application\SettingsDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProposalController extends Controller
{
    public function __construct(private readonly ProposalService $proposals) {}

    private function rules(bool $creating): array
    {
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:200'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'currency' => ['nullable', Rule::in(SettingsDefinition::CURRENCIES)], 'body_html' => [$creating ? 'required' : 'sometimes', 'string', 'max:200000'],
        ];
    }

    public function store(Request $request, Deal $deal): JsonResponse
    {
        $this->authorize('update', $deal);

        return ApiResponse::success($this->proposals->create($deal, $request->validate($this->rules(true))), 'Proposal draft created.', 201);
    }

    public function update(Request $request, Proposal $proposal): JsonResponse
    {
        $this->authorize('update', $proposal->deal);

        return ApiResponse::success($this->proposals->update($proposal, $request->validate($this->rules(false))), 'Proposal updated.');
    }

    public function status(Request $request, Proposal $proposal): JsonResponse
    {
        $this->authorize('update', $proposal->deal);

        return ApiResponse::success($this->proposals->changeStatus($proposal, $request->validate(['status' => ['required', 'in:sent,accepted,rejected']])['status']), 'Proposal updated.');
    }

    public function pdf(Proposal $proposal): Response
    {
        $this->authorize('view', $proposal->deal);

        return $this->proposals->pdf($proposal);
    }
}
