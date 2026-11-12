<?php

namespace App\Modules\Outreach\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Outreach\Application\EmailSendingService;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DeliveryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('emails.view');
        $page = EmailDelivery::query()->with(['draft.company:id,uuid,name', 'events'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(25);

        return ApiResponse::success($page->getCollection()->map(fn ($d) => [
            'uuid' => $d->uuid, 'status' => $d->status, 'to_email' => $d->to_email, 'subject' => $d->subject, 'version' => $d->version,
            'attempts' => $d->attempts, 'error_message' => $d->error_message, 'company' => $d->draft?->company?->only(['uuid', 'name']),
            'draft_uuid' => $d->draft?->uuid, 'queued_at' => $d->queued_at?->toIso8601String(), 'sent_at' => $d->sent_at?->toIso8601String(),
            'events' => $d->events->map(fn ($e) => ['event' => $e->event, 'details' => $e->details, 'created_at' => $e->created_at?->toIso8601String()]),
        ]), meta: ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]);
    }

    public function retry(EmailDelivery $delivery, EmailSendingService $service): JsonResponse
    {
        Gate::authorize('emails.send');
        $service->retry($delivery);

        return ApiResponse::success(['status' => $delivery->fresh()->status], 'Delivery re-queued.');
    }
}
