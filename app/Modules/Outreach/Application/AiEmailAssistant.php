<?php

namespace App\Modules\Outreach\Application;

use App\Modules\AIAnalysis\Application\Definitions\EmailGenerationDefinition;
use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisStatus;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Outreach\Domain\Models\EmailDraft;

/** Composer actions backed by the AI module. Results are applied only on explicit user request. */
class AiEmailAssistant
{
    public function __construct(private readonly AiAnalysisService $ai, private readonly DraftService $drafts) {}

    public function request(EmailDraft $draft, string $action, ?string $approach = null): AiAnalysis
    {
        if (! array_key_exists($action, EmailGenerationDefinition::ACTIONS)) {
            throw new BusinessRuleException('Unknown assistant action.');
        }
        if (! $draft->status->isEditable()) {
            throw new BusinessRuleException('This email can no longer be edited.', 'not_editable');
        }

        return $this->ai->request(AiAnalysisType::EmailGeneration, $draft->company, null, [
            'action' => $action,
            'approach' => $approach ?? 'consultative',
            'language' => $draft->language,
            'draft_uuid' => $draft->uuid,
            'current_draft' => in_array($action, ['generate', 'regenerate'], true) ? '' : $draft->body_html,
            'sender_name' => settings('email.sender_name') ?: null,
            'sender_company' => settings('email.sender_company') ?: null,
            'reply_to' => settings('email.reply_to') ?: (settings('email.footer_email') ?: null),
            'sender_phone' => settings('email.footer_phone') ?: null,
            'agency_services' => settings('ai.agency_services') ?: null,
            'marketing_review' => (bool) settings('ai.email_marketing_review', true),
        ]);
    }

    public function apply(EmailDraft $draft, AiAnalysis $ai): EmailDraft
    {
        if ($ai->type !== AiAnalysisType::EmailGeneration || ($ai->context['draft_uuid'] ?? null) !== $draft->uuid) {
            throw new BusinessRuleException('This AI result does not belong to this email.');
        }
        if ($ai->status !== AiAnalysisStatus::Completed || ! $ai->result) {
            throw new BusinessRuleException('The AI result is not ready.', 'not_ready');
        }

        return $this->drafts->update($draft, $this->format($ai->result->result), 'ai:'.($ai->context['action'] ?? 'generate'));
    }

    /** @return array{subject: string, body_html: string} */
    public function format(array $r): array
    {
        $p = fn (?string $t) => $t ? '<p>'.nl2br(e(trim($t)), false).'</p>' : '';
        $findings = '';
        if (! empty($r['findings'])) {
            $findings = '<ul>'.implode('', array_map(fn ($f) => '<li>'.e($f['text']).'</li>', $r['findings'])).'</ul>';
        }

        // The signature is the configured sender, never an AI guess or a placeholder.
        $sender = array_filter([settings('email.sender_name'), settings('email.sender_company')]);
        if (settings('email.sender_name')) {
            $r['signature'] = implode("\n", $sender);
        }

        return [
            'subject' => trim($r['subject']),
            'body_html' => $p($r['greeting']).$p($r['introduction']).$p($r['main_message']).$findings
                .$p($r['value_proposition']).$p($r['call_to_action']).$p($r['closing']).$p($r['signature']),
        ];
    }
}
