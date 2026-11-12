<?php

namespace App\Modules\Outreach\Application;

use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TemplateService
{
    public function __construct(private readonly EmailHtmlSanitizer $sanitizer, private readonly AuditLogger $audit) {}

    /** @param array{name: string, language: string, category: string, subject: string, body_html: string, active?: bool} $data */
    public function create(array $data): EmailTemplate
    {
        return DB::transaction(function () use ($data) {
            $template = EmailTemplate::create([
                'name' => $data['name'], 'language' => $data['language'], 'category' => $data['category'],
                'subject' => strip_tags($data['subject']), 'body_html' => $this->sanitizer->clean($data['body_html']),
                'active' => $data['active'] ?? true, 'version' => 1, 'created_by' => Auth::id(),
            ]);
            $template->versions()->create(['version' => 1, 'subject' => $template->subject, 'body_html' => $template->body_html, 'created_by' => Auth::id()]);

            return $template;
        });
    }

    /** Content changes create a new version; metadata changes do not. */
    public function update(EmailTemplate $template, array $data): EmailTemplate
    {
        return DB::transaction(function () use ($template, $data) {
            $subject = isset($data['subject']) ? strip_tags($data['subject']) : $template->subject;
            $body = isset($data['body_html']) ? $this->sanitizer->clean($data['body_html']) : $template->body_html;
            $contentChanged = $subject !== $template->subject || $body !== $template->body_html;
            $template->fill(array_intersect_key($data, array_flip(['name', 'language', 'category', 'active'])) + ['subject' => $subject, 'body_html' => $body]);
            if ($contentChanged) {
                $template->version++;
                $template->versions()->create(['version' => $template->version, 'subject' => $subject, 'body_html' => $body, 'created_by' => Auth::id()]);
            }
            $template->save();
            $this->audit->record('template.updated', 'email_template', $template->id, [], ['version' => $template->version, 'active' => $template->active]);

            return $template;
        });
    }
}
