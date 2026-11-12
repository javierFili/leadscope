<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use App\Modules\Reports\Domain\Models\ReportVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DraftService
{
    public function __construct(
        private readonly EmailHtmlSanitizer $sanitizer,
        private readonly VariableRenderer $variables,
        private readonly ActivityLogger $activity,
    ) {}

    /** Opens the latest editable draft of the company or creates a new one. */
    public function openForCompany(Company $company, ?EmailTemplate $template = null): EmailDraft
    {
        $existing = EmailDraft::query()->where('company_id', $company->id)
            ->whereIn('status', [EmailStatus::Draft, EmailStatus::ChangesRequested, EmailStatus::PendingReview, EmailStatus::Approved, EmailStatus::EligibleForSending])
            ->latest('id')->first();
        if ($existing && ! $template) {
            return $existing;
        }

        return DB::transaction(function () use ($company, $template) {
            $template ??= EmailTemplate::query()->where('active', true)->where('language', config('outreach.default_language'))->where('category', 'first_contact')->oldest('id')->first();
            $contact = $company->contacts()->where('type', ContactType::Email)->orderByDesc('is_primary')->first();
            $subject = $template ? $this->variables->renderText($template->subject, $company) : '';
            $body = $template ? $this->variables->render($template->body_html, $company)['html'] : '<p></p>';

            $draft = EmailDraft::create([
                'company_id' => $company->id, 'email_template_id' => $template?->id, 'company_contact_id' => $contact?->id,
                'to_email' => $contact?->normalized_value, 'cc' => [], 'bcc' => [], 'subject' => $subject,
                'body_html' => $this->sanitizer->clean($body), 'language' => $template?->language ?? config('outreach.default_language'),
                'status' => EmailStatus::Draft, 'current_version' => 1, 'created_by' => Auth::id(), 'updated_by' => Auth::id(),
            ]);
            $this->snapshot($draft, $template ? 'template' : 'manual');
            $this->activity->log('Outreach', 'email.draft_created', 'Email draft created for “:name”', 'email_draft', $draft->id, $company->id, replace: ['name' => $company->name]);

            return $draft;
        });
    }

    /**
     * Saves composer changes. Any content change creates a version and, if the
     * draft had been reviewed/approved, invalidates that approval (back to Draft).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(EmailDraft $draft, array $data, string $source = 'manual'): EmailDraft
    {
        if (! $draft->status->isEditable()) {
            throw new BusinessRuleException('This email can no longer be edited (:status).', 'not_editable', [], ['status' => __($draft->status->label())]);
        }

        return DB::transaction(function () use ($draft, $data, $source) {
            $draft = EmailDraft::query()->lockForUpdate()->findOrFail($draft->id);
            if (array_key_exists('company_contact_id', $data) && $data['company_contact_id']) {
                $contact = $draft->company->contacts()->where('type', ContactType::Email)->findOrFail($data['company_contact_id']);
                $data['to_email'] = $contact->normalized_value;
            }
            $new = [
                'to_email' => array_key_exists('to_email', $data) ? (strtolower(trim((string) $data['to_email'])) ?: null) : $draft->to_email,
                'cc' => array_key_exists('cc', $data) ? $this->emails($data['cc']) : ($draft->cc ?? []),
                'bcc' => array_key_exists('bcc', $data) ? $this->emails($data['bcc']) : ($draft->bcc ?? []),
                'subject' => array_key_exists('subject', $data) ? trim(strip_tags((string) $data['subject'])) : $draft->subject,
                'body_html' => array_key_exists('body_html', $data) ? $this->sanitizer->clean($data['body_html']) : $draft->body_html,
            ];
            $changed = $new['to_email'] !== $draft->to_email || $new['cc'] !== ($draft->cc ?? []) || $new['bcc'] !== ($draft->bcc ?? [])
                || $new['subject'] !== $draft->subject || $new['body_html'] !== $draft->body_html;
            if (! $changed) {
                return $draft;
            }

            $wasReviewed = in_array($draft->status, [EmailStatus::Approved, EmailStatus::EligibleForSending, EmailStatus::PendingReview, EmailStatus::Suppressed, EmailStatus::OptedOut, EmailStatus::Failed, EmailStatus::ChangesRequested], true);
            $draft->fill($new + [
                'company_contact_id' => $data['company_contact_id'] ?? ($new['to_email'] === $draft->to_email ? $draft->company_contact_id : null),
                'current_version' => $draft->current_version + 1,
                'updated_by' => Auth::id(),
            ]);
            if ($wasReviewed) {
                $draft->fill(['status' => EmailStatus::Draft, 'approved_by' => null, 'approved_at' => null, 'approved_version' => null, 'last_eligibility' => null]);
            }
            $draft->save();
            $this->snapshot($draft, $source);

            return $draft;
        });
    }

    public function attachReport(EmailDraft $draft, ReportVersion $version): void
    {
        if ($version->report->company_id !== $draft->company_id) {
            throw new BusinessRuleException('The report belongs to another company.');
        }
        if (! Storage::disk('local')->exists($version->file_path) || Storage::disk('local')->mimeType($version->file_path) !== 'application/pdf') {
            throw new BusinessRuleException('The report file is not available or is not a PDF.');
        }
        if ($version->file_size > 10 * 1024 * 1024) {
            throw new BusinessRuleException('The report exceeds the 10 MB attachment limit.');
        }
        if ($draft->attachments()->where('report_version_id', $version->id)->exists()) {
            return;
        }
        DB::transaction(function () use ($draft, $version) {
            $draft->attachments()->create(['report_version_id' => $version->id, 'filename' => $version->filename(), 'size' => $version->file_size]);
            $this->touchContent($draft, 'attachment');
        });
    }

    public function detachReport(EmailDraft $draft, int $attachmentId): void
    {
        if (! $draft->status->isEditable()) {
            throw new BusinessRuleException('This email can no longer be edited.', 'not_editable');
        }
        DB::transaction(function () use ($draft, $attachmentId) {
            $draft->attachments()->whereKey($attachmentId)->delete();
            $this->touchContent($draft, 'attachment');
        });
    }

    /** Attachments are part of what gets approved: changing them creates a version and resets approval. */
    private function touchContent(EmailDraft $draft, string $source): void
    {
        if (! $draft->status->isEditable()) {
            throw new BusinessRuleException('This email can no longer be edited.', 'not_editable');
        }
        $reset = $draft->status !== EmailStatus::Draft;
        $draft->forceFill(['current_version' => $draft->current_version + 1, 'updated_by' => Auth::id()]
            + ($reset ? ['status' => EmailStatus::Draft, 'approved_by' => null, 'approved_at' => null, 'approved_version' => null, 'last_eligibility' => null] : []))->save();
        $this->snapshot($draft, $source);
    }

    public function snapshot(EmailDraft $draft, string $source): void
    {
        $draft->versions()->create([
            'version' => $draft->current_version, 'to_email' => $draft->to_email, 'cc' => $draft->cc, 'bcc' => $draft->bcc,
            'subject' => $draft->subject, 'body_html' => $draft->body_html, 'change_source' => $source, 'created_by' => Auth::id(),
        ]);
    }

    /** @return list<string> */
    private function emails(mixed $list): array
    {
        $out = [];
        foreach ((array) $list as $e) {
            $e = strtolower(trim((string) $e));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $out[] = $e;
            }
        }

        return array_values(array_unique($out));
    }
}
