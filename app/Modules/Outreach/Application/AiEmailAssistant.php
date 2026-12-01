<?php

namespace App\Modules\Outreach\Application;

use App\Modules\AIAnalysis\Application\Definitions\EmailGenerationDefinition;
use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisStatus;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Composer actions backed by the AI module. Results are applied only on explicit user request. */
class AiEmailAssistant
{
    public function __construct(private readonly AiAnalysisService $ai, private readonly DraftService $drafts) {}

    /** @param array<string, mixed> $extra extra context (e.g. auto_apply) */
    public function request(EmailDraft $draft, string $action, ?string $approach = null, array $extra = []): AiAnalysis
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
        ] + $extra);
    }

    /**
     * A brand-new draft opened without choosing a template is written by the AI
     * straight away; the result replaces the template text automatically when ready
     * (see autoApply). If the AI is unavailable the template text stays.
     */
    public function autoGenerateIfNew(EmailDraft $draft, bool $templateChosen = false): ?AiAnalysis
    {
        if (! $draft->wasRecentlyCreated || $templateChosen) {
            return null;
        }
        try {
            return $this->request($draft, 'generate', null, ['auto_apply' => true, 'base_version' => $draft->current_version]);
        } catch (Throwable $e) {
            Log::channel('ai')->warning('email.auto_generate_skipped', ['draft' => $draft->uuid, 'reason' => mb_substr($e->getMessage(), 0, 300)]);

            return null;
        }
    }

    /**
     * Applies an automatic generation to its draft, but only if nobody has
     * edited the draft in the meantime (otherwise it stays as a proposal).
     */
    public function autoApply(AiAnalysis $ai): bool
    {
        if ($ai->type !== AiAnalysisType::EmailGeneration || ! ($ai->context['auto_apply'] ?? false)) {
            return false;
        }
        $draft = EmailDraft::query()->where('uuid', $ai->context['draft_uuid'] ?? '')->first();
        if (! $draft || ! $draft->status->isEditable() || $draft->current_version !== ($ai->context['base_version'] ?? null)) {
            return false;
        }
        $this->apply($draft, $ai);

        return true;
    }

    /** Automatic generation still in progress for this draft (the composer polls it). */
    public function pendingAutoGeneration(EmailDraft $draft): ?AiAnalysis
    {
        return AiAnalysis::query()->where('company_id', $draft->company_id)->where('type', AiAnalysisType::EmailGeneration)
            ->whereIn('status', [AiAnalysisStatus::Queued, AiAnalysisStatus::Running])
            ->where('context->draft_uuid', $draft->uuid)->where('context->auto_apply', true)
            ->latest('id')->first();
    }

    public function apply(EmailDraft $draft, AiAnalysis $ai): EmailDraft
    {
        if ($ai->type !== AiAnalysisType::EmailGeneration || ($ai->context['draft_uuid'] ?? null) !== $draft->uuid) {
            throw new BusinessRuleException('This AI result does not belong to this email.');
        }
        if ($ai->status !== AiAnalysisStatus::Completed || ! $ai->result) {
            throw new BusinessRuleException('The AI result is not ready.', 'not_ready');
        }

        $contact = $draft->to_email
            ? $draft->company->contacts()->where('type', ContactType::Email)->where('normalized_value', $draft->to_email)->first()
            : null;

        return $this->drafts->update($draft, $this->format($ai->result->result, $ai->language, $contact?->source), 'ai:'.($ai->context['action'] ?? 'generate'));
    }

    /**
     * Assembles the email: FIXED texts (EmailGenerationDefinition::FIXED_TEXTS, word for word)
     * around the parts written by the AI. Order: 1 opening · 2 reason · 3 site · 4 GDPR (only
     * if present) · 5 other issues + findings · 6 pitch · 7 question · 8 source notice (where the
     * address was obtained + opt-out, never written by the AI) · 9 closing + signature.
     *
     * @return array{subject: string, body_html: string}
     */
    public function format(array $r, ?string $language = null, ?string $contactSource = null): array
    {
        $fixed = EmailGenerationDefinition::fixedTexts($language);
        $p = fn (?string $t) => $t !== null && trim($t) !== '' ? '<p>'.nl2br(e(trim($t)), false).'</p>' : '';
        $findings = empty($r['findings']) ? ''
            : '<ul>'.implode('', array_map(fn ($f) => '<li>'.e($f['text']).'</li>', $r['findings'])).'</ul>';
        $name = settings('email.sender_name') ?: '[Nombre]';
        $company = settings('email.sender_company') ?: '[Empresa]';
        $signature = implode("\n", array_filter([$name, settings('email.sender_company')]));

        return [
            'subject' => trim($r['subject']),
            'body_html' => $p(strtr($fixed['opening'], [':name' => $name, ':company' => $company]))
                .$p($fixed['reason'])
                .$p($r['site_overview'] ?? null)
                .$p($r['gdpr_issues'] ?? null)
                .$p($r['other_issues'] ?? null).$findings
                .$p($fixed['pitch'])
                .$p($fixed['question'])
                .$p(EmailGenerationDefinition::sourceNotice($contactSource, $language))
                .$p($fixed['closing']."\n".$signature),
        ];
    }
}
