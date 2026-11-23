<?php

namespace App\Modules\Leads\Presentation\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Core\Domain\Models\ActivityLog;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Domain\Models\CompanyContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Notes, contacts, history and running background work of a company file. */
class CompanyDetailsApiController extends Controller
{
    public function __construct(private readonly CompanyService $service) {}

    public function notes(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        return ApiResponse::success($company->notes()->with('user:id,name')->limit(100)->get()->map(fn ($n) => [
            'id' => $n->id, 'body' => $n->body, 'user' => $n->user?->name, 'created_at' => $n->created_at?->toIso8601String(),
        ]));
    }

    public function storeNote(Request $request, Company $company): JsonResponse
    {
        $this->authorize('addNote', $company);
        $note = $this->service->addNote($company, $request->validate(['body' => ['required', 'string', 'max:5000']])['body']);

        return ApiResponse::success(['id' => $note->id], 'Note added.', 201);
    }

    public function storeContact(Request $request, Company $company): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        $v = $request->validate([
            'type' => ['required', Rule::enum(ContactType::class)],
            'value' => ['required', 'string', 'max:500', Rule::when($request->input('type') === 'email', ['email'])],
            'source' => ['required', 'string', 'max:40'],
            'source_reference' => ['nullable', 'string', 'max:500'],
            'label' => ['nullable', 'string', 'max:120'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);
        $contact = $this->service->addContact($company, ContactType::from($v['type']), $v['value'], $v['source'], $v['source_reference'] ?? null, $v['label'] ?? null, (bool) ($v['is_primary'] ?? false));

        return ApiResponse::success(['id' => $contact->id], 'Contact added.', 201);
    }

    public function verifyContact(Company $company, CompanyContact $contact): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        abort_unless($contact->company_id === $company->id, 404);
        $this->service->verifyContact($contact);

        return ApiResponse::success(null, 'Contact marked as verified. Note: verification does not authorize commercial communications.');
    }

    public function destroyContact(Company $company, CompanyContact $contact): JsonResponse
    {
        $this->authorize('manageContacts', $company);
        abort_unless($contact->company_id === $company->id, 404);
        $this->service->removeContact($contact);

        return ApiResponse::success(null, 'Contact removed.');
    }

    /** Unified timeline: activity log (all modules) + commercial status history. */
    public function history(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        $activity = ActivityLog::query()->where('company_id', $company->id)->with('user:id,name')->latest('created_at')->limit(200)->get()
            ->map(fn (ActivityLog $a) => [
                'id' => 'a'.$a->id, 'module' => $a->module, 'action' => $a->action, 'level' => $a->level,
                'description' => $a->displayDescription(), 'user' => $a->user?->name, 'created_at' => $a->created_at?->toIso8601String(),
            ]);
        $status = $company->statusHistory()->with('user:id,name')->get()->map(fn ($h) => [
            'id' => 's'.$h->id, 'from' => $h->from_status, 'to' => $h->to_status, 'reason' => $h->reason,
            'user' => $h->user?->name, 'created_at' => $h->created_at?->toIso8601String(),
        ]);

        return ApiResponse::success(['activity' => $activity, 'status_history' => $status]);
    }

    /**
     * Background work (analysis, assessments, opportunities, AI, reports) still queued or running for this company,
     * so the lead page can show what is being processed. `percent` is null when the work is not measurable.
     */
    public function processes(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        $processes = TrackedProcess::query()->active()->where('company_id', $company->id)->oldest('id')->limit(20)->get()
            ->map(fn (TrackedProcess $p) => [
                'uuid' => $p->uuid, 'module' => $p->module, 'type' => $p->type, 'label' => $p->displayLabel(), 'status' => $p->status->value,
                'progress' => ['current' => $p->progress_current, 'total' => $p->progress_total, 'percent' => $p->progressPercent()],
                'created_at' => $p->created_at?->toIso8601String(), 'started_at' => $p->started_at?->toIso8601String(),
            ]);

        return ApiResponse::success($processes);
    }
}
