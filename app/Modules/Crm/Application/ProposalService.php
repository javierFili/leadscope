<?php

namespace App\Modules\Crm\Application;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Domain\Models\Proposal;
use App\Modules\Outreach\Application\EmailHtmlSanitizer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proposals are written by a person (AI drafting arrives in phase 4). Each new proposal of a deal is a new version;
 * only drafts can be edited. Sending is done outside the app and recorded here ("mark as sent").
 */
class ProposalService
{
    public function __construct(
        private readonly DealService $deals,
        private readonly EmailHtmlSanitizer $sanitizer,
        private readonly ActivityLogger $activity,
    ) {}

    public function create(Deal $deal, array $data): Proposal
    {
        return DB::transaction(fn () => $deal->proposals()->create([
            'version' => (int) $deal->proposals()->reorder()->max('version') + 1,
            'title' => $data['title'], 'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? $deal->currency,
            'body_html' => $this->sanitizer->clean($data['body_html'] ?? ''), 'status' => 'draft', 'created_by' => Auth::id(),
        ]));
    }

    public function update(Proposal $proposal, array $data): Proposal
    {
        if ($proposal->status !== 'draft') {
            throw new BusinessRuleException('Only a draft proposal can be edited. Create a new version instead.', 'proposal_not_draft');
        }
        if (array_key_exists('body_html', $data)) {
            $data['body_html'] = $this->sanitizer->clean((string) $data['body_html']);
        }
        $proposal->update(array_intersect_key($data, array_flip(['title', 'amount', 'currency', 'body_html'])));

        return $proposal;
    }

    /** draft → sent → accepted | rejected. Sending moves the deal forward to "Proposal sent". */
    public function changeStatus(Proposal $proposal, string $status): Proposal
    {
        $allowed = ['draft' => ['sent'], 'sent' => ['accepted', 'rejected']][$proposal->status] ?? [];
        if (! in_array($status, $allowed, true)) {
            throw new BusinessRuleException('This proposal cannot change to that status.', 'invalid_proposal_status');
        }

        return DB::transaction(function () use ($proposal, $status) {
            $proposal->update(['status' => $status] + ($status === 'sent' ? ['sent_at' => now()] : ['decided_at' => now()]));
            $deal = $proposal->deal;
            if ($status === 'sent') {
                CrmActivity::create([
                    'company_id' => $deal->company_id, 'deal_id' => $deal->id, 'user_id' => Auth::id(), 'type' => ActivityType::Proposal, 'direction' => 'outbound',
                    'subject' => mb_substr("Proposal v{$proposal->version} sent: {$proposal->title}", 0, 255), 'done_at' => now(), 'related_type' => 'proposal', 'related_id' => $proposal->id, 'automatic' => true,
                ]);
                if ($deal->isOpen() && $deal->stage->isBefore(DealStage::ProposalSent)) {
                    $this->deals->moveStage($deal, DealStage::ProposalSent, ['reason' => "Proposal v{$proposal->version} sent"], false, 'proposal.sent');
                }
            }
            $this->activity->log('Crm', "proposal.{$status}", 'Proposal v:version of “:title” marked as :status', 'proposal', $proposal->id, $deal->company_id,
                replace: ['version' => $proposal->version, 'title' => $deal->title, 'status' => ['t' => $status]]);

            return $proposal;
        });
    }

    public function pdf(Proposal $proposal): Response
    {
        $deal = $proposal->deal->load('company');
        $html = view('crm::proposal', ['proposal' => $proposal, 'deal' => $deal, 'sender' => settings('email.sender_company', '')])->render();

        return Pdf::loadHTML($html)->setPaper('a4')->download('proposal-'.str($deal->company->name)->slug().'-v'.$proposal->version.'.pdf');
    }
}
