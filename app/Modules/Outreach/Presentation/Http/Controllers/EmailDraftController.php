<?php

namespace App\Modules\Outreach\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\Compliance\Domain\DTOs\EligibilityResult;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Outreach\Application\AiEmailAssistant;
use App\Modules\Outreach\Application\DraftService;
use App\Modules\Outreach\Application\EmailSendingService;
use App\Modules\Outreach\Application\ReviewService;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Presentation\Http\Requests\UpdateDraftRequest;
use App\Modules\Reports\Domain\Models\ReportVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailDraftController extends Controller
{
    private const BOX_STATUSES = [
        'drafts' => ['draft', 'changes_requested'],
        'review' => ['pending_review'],
        'approved' => ['approved', 'eligible_for_sending', 'queued', 'sending'],
        'history' => ['sent', 'failed', 'suppressed', 'opted_out'],
    ];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', EmailDraft::class);
        $v = $request->validate(['box' => ['nullable', Rule::in(array_keys(self::BOX_STATUSES))], 'search' => ['nullable', 'string', 'max:120'], 'company' => ['nullable', 'uuid']]);
        $page = EmailDraft::query()->with(['company:id,uuid,name', 'updater:id,name', 'approver:id,name'])
            ->withCount('attachments')
            ->when($v['box'] ?? null, fn ($q, $b) => $q->whereIn('status', self::BOX_STATUSES[$b]))
            ->when($v['company'] ?? null, fn ($q, $c) => $q->whereHas('company', fn ($q) => $q->where('uuid', $c)))
            ->when($v['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('subject', 'like', "%{$s}%")->orWhere('to_email', 'like', "%{$s}%")->orWhereHas('company', fn ($c) => $c->where('name', 'like', "%{$s}%"))))
            ->latest('updated_at')->paginate(20);
        $counts = collect(self::BOX_STATUSES)->map(fn ($statuses) => EmailDraft::whereIn('status', $statuses)->count());

        return ApiResponse::success($page->getCollection()->map(fn ($d) => $this->summary($d)), meta: [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(), 'counts' => $counts,
        ]);
    }

    public function show(EmailDraft $draft): JsonResponse
    {
        $this->authorize('view', $draft);
        $draft->load(['company', 'versions.creator:id,name', 'approvals.reviewer:id,name', 'attachments.reportVersion.report', 'deliveries.events', 'updater:id,name', 'approver:id,name', 'creator:id,name']);

        return ApiResponse::success($this->summary($draft) + [
            'cc' => $draft->cc ?? [], 'bcc' => $draft->bcc ?? [], 'body_html' => $draft->body_html, 'language' => $draft->language,
            'company_contact_id' => $draft->company_contact_id, 'approved_version' => $draft->approved_version,
            'eligibility' => EligibilityResult::translate($draft->last_eligibility), 'eligibility_checked_at' => $draft->eligibility_checked_at?->toIso8601String(),
            'editable' => $draft->status->isEditable(),
            'pending_ai' => ($pending = app(AiEmailAssistant::class)->pendingAutoGeneration($draft)) ? ['uuid' => $pending->uuid, 'status' => $pending->status->value] : null,
            'contacts' => $draft->company->contacts()->where('type', ContactType::Email)->get()->map(fn ($c) => [
                'id' => $c->id, 'email' => $c->normalized_value, 'source' => $c->source, 'source_reference' => $c->source_reference, 'verified' => $c->verified_at !== null, 'is_primary' => $c->is_primary,
            ]),
            'versions' => $draft->versions->map(fn ($v) => ['version' => $v->version, 'subject' => $v->subject, 'change_source' => $v->change_source, 'to_email' => $v->to_email, 'created_by' => $v->creator?->name, 'created_at' => $v->created_at?->toIso8601String()]),
            'approvals' => $draft->approvals->map(fn ($a) => ['version' => $a->version, 'decision' => $a->decision, 'comment' => $a->comment, 'reviewer' => $a->reviewer?->name, 'created_at' => $a->created_at?->toIso8601String()]),
            'attachments' => $draft->attachments->map(fn ($a) => ['id' => $a->id, 'report_version_id' => $a->report_version_id, 'filename' => $a->filename, 'size' => $a->size, 'report_uuid' => $a->reportVersion->report->uuid, 'version' => $a->reportVersion->version]),
            'available_reports' => ReportVersion::query()->whereHas('report', fn ($q) => $q->where('company_id', $draft->company_id))->with('report')->latest('id')->limit(20)->get()
                ->map(fn ($v) => ['id' => $v->id, 'title' => $v->report->title, 'version' => $v->version, 'size' => $v->file_size, 'generated_at' => $v->generated_at?->toIso8601String()]),
            'deliveries' => $draft->deliveries->map(fn ($d) => $this->delivery($d)),
        ]);
    }

    public function update(UpdateDraftRequest $request, EmailDraft $draft, DraftService $drafts): JsonResponse
    {
        $draft = $drafts->update($draft, $request->validated());

        return ApiResponse::success(['version' => $draft->current_version, 'status' => $draft->status->value, 'body_html' => $draft->body_html, 'subject' => $draft->subject], 'Draft saved.');
    }

    public function restore(EmailDraft $draft, int $version, DraftService $drafts): JsonResponse
    {
        $this->authorize('update', $draft);
        $old = $draft->versions()->where('version', $version)->firstOrFail();
        $draft = $drafts->update($draft, ['subject' => $old->subject, 'body_html' => $old->body_html, 'to_email' => $old->to_email, 'cc' => $old->cc ?? [], 'bcc' => $old->bcc ?? []], "restore:v{$version}");

        return ApiResponse::success(['version' => $draft->current_version], __('Version :version restored as a new version.', ['version' => $version]));
    }

    public function submit(Request $request, EmailDraft $draft, ReviewService $review): JsonResponse
    {
        $this->authorize('submit', $draft);
        $review->submit($draft, $request->user());

        return ApiResponse::success(['status' => $draft->fresh()->status->value], 'Review requested.');
    }

    public function review(Request $request, EmailDraft $draft, ReviewService $review): JsonResponse
    {
        $this->authorize('review', $draft);
        $v = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected', 'changes_requested'])], 'comment' => ['nullable', 'string', 'max:2000']]);
        $draft = $review->decide($draft, $request->user(), $v['decision'], $v['comment'] ?? null);

        return ApiResponse::success(['status' => $draft->status->value, 'eligibility' => EligibilityResult::translate($draft->last_eligibility)], match ($v['decision']) {
            'approved' => $draft->status === EmailStatus::EligibleForSending ? 'Approved and eligible for sending.' : 'Approved. Sending is blocked until compliance requirements are met.',
            'changes_requested' => 'Changes requested.',
            default => 'Draft rejected.',
        });
    }

    public function comment(Request $request, EmailDraft $draft, ReviewService $review): JsonResponse
    {
        $this->authorize('view', $draft);
        abort_unless($request->user()->can('review', $draft) || $request->user()->can('update', $draft), 403);
        $review->comment($draft, $request->user(), $request->validate(['comment' => ['required', 'string', 'max:2000']])['comment']);

        return ApiResponse::success(null, 'Comment added.', 201);
    }

    public function eligibility(EmailDraft $draft, ReviewService $review): JsonResponse
    {
        $this->authorize('view', $draft);
        $draft = $review->refreshEligibility($draft);

        return ApiResponse::success(['status' => $draft->status->value, 'eligibility' => EligibilityResult::translate($draft->fresh()->last_eligibility)]);
    }

    public function send(EmailDraft $draft, EmailSendingService $sending): JsonResponse
    {
        $this->authorize('send', $draft);
        $delivery = $sending->queue($draft);

        return ApiResponse::success($this->delivery($delivery->fresh('events')), 'Email queued for sending.', 202);
    }

    public function assistant(Request $request, EmailDraft $draft, AiEmailAssistant $assistant): JsonResponse
    {
        $this->authorize('update', $draft);
        $v = $request->validate(['action' => ['required', 'string'], 'approach' => ['nullable', Rule::in(['consultative', 'value', 'direct'])]]);
        $ai = $assistant->request($draft, $v['action'], $v['approach'] ?? null);

        return ApiResponse::success(['uuid' => $ai->uuid, 'status' => $ai->status->value], 'The assistant is writing…', 202);
    }

    public function applyAssistant(EmailDraft $draft, AiAnalysis $aiAnalysis, AiEmailAssistant $assistant): JsonResponse
    {
        $this->authorize('update', $draft);
        $draft = $assistant->apply($draft, $aiAnalysis);

        return ApiResponse::success(['version' => $draft->current_version, 'subject' => $draft->subject, 'body_html' => $draft->body_html, 'status' => $draft->status->value, 'warnings' => $aiAnalysis->result->result['warnings'] ?? []], 'Assistant text applied as a new version.');
    }

    public function attach(Request $request, EmailDraft $draft, DraftService $drafts): JsonResponse
    {
        $this->authorize('update', $draft);
        $version = ReportVersion::findOrFail($request->validate(['report_version_id' => ['required', 'integer']])['report_version_id']);
        $drafts->attachReport($draft, $version);

        return ApiResponse::success(null, 'Report attached.', 201);
    }

    public function detach(EmailDraft $draft, int $attachment, DraftService $drafts): JsonResponse
    {
        $this->authorize('update', $draft);
        $drafts->detachReport($draft, $attachment);

        return ApiResponse::success(null, 'Attachment removed.');
    }

    private function summary(EmailDraft $d): array
    {
        return [
            'uuid' => $d->uuid, 'status' => $d->status->value, 'subject' => $d->subject, 'to_email' => $d->to_email,
            'version' => $d->current_version, 'company' => $d->company?->only(['uuid', 'name']),
            'updated_by' => $d->updater?->name, 'approved_by' => $d->approver?->name, 'approved_at' => $d->approved_at?->toIso8601String(),
            'attachments_count' => $d->attachments_count ?? null, 'updated_at' => $d->updated_at?->toIso8601String(),
            'eligibility_status' => $d->last_eligibility['status'] ?? null,
        ];
    }

    private function delivery($d): array
    {
        return [
            'uuid' => $d->uuid, 'status' => $d->status, 'version' => $d->version, 'to_email' => $d->to_email, 'attempts' => $d->attempts,
            'error_message' => $d->error_message, 'queued_at' => $d->queued_at?->toIso8601String(), 'sent_at' => $d->sent_at?->toIso8601String(),
            'events' => $d->relationLoaded('events') ? $d->events->map(fn ($e) => ['event' => $e->event, 'details' => $e->details, 'created_at' => $e->created_at?->toIso8601String()]) : [],
        ];
    }
}
