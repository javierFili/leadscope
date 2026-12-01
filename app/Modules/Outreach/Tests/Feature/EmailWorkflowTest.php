<?php

namespace App\Modules\Outreach\Tests\Feature;

use App\Modules\AIAnalysis\Application\Services\AiAnalysisRunner;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Jobs\RunAiAnalysisJob;
use App\Modules\AIAnalysis\Tests\ClaudeFixtures;
use App\Modules\Compliance\Application\ComplianceService;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Application\EmailSendingService;
use App\Modules\Outreach\Database\Seeders\EmailTemplateSeeder;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Outreach\Domain\Models\EmailTemplate;
use App\Modules\Outreach\Jobs\RetryFailedEmailJob;
use App\Modules\Outreach\Jobs\SendEmailJob;
use App\Modules\Outreach\Mail\OutreachMail;
use App\Modules\Reports\Domain\Models\Report;
use App\Modules\Settings\Application\SettingsRepository;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmailWorkflowTest extends TestCase
{
    use ClaudeFixtures, RefreshDatabase;

    private User $analyst;

    private User $reviewer;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        config(['compliance.require_legal_basis' => true]);
        $this->allowContact('IT');
        // These tests follow an Italian lead; the default language is Spanish since LeadScope 2.0.
        config(['outreach.default_language' => 'it']);
        Storage::fake('local');
        $this->seed(EmailTemplateSeeder::class);
        $this->analyst = $this->userWithRole(Role::Analyst, ['name' => 'Ana Lyst']);
        $this->reviewer = $this->userWithRole(Role::Reviewer);
        $this->admin = $this->userWithRole(Role::Administrator);
        $this->actingAs($this->admin);
        app(SettingsRepository::class)->updateGroup('email', ['sender_name' => 'Giulia Bianchi', 'sender_company' => 'Solutiontec', 'signature_html' => '<p>Giulia Bianchi<br>Solutiontec</p>', 'footer_email' => 'info@solutiontec.it']);
        $this->company = Company::factory()->create(['name' => 'Trattoria Da Mario', 'website' => 'https://www.damario.example']);
        app(CompanyService::class)->addContact($this->company, ContactType::Email, 'info@damario.example', 'website', 'Contact page /contatti');
    }

    private function openDraft(): EmailDraft
    {
        $this->actingAs($this->analyst);
        $this->get("/emails/compose/{$this->company->uuid}")->assertRedirect();

        return EmailDraft::firstOrFail();
    }

    private function approve(EmailDraft $draft): void
    {
        $this->actingAs($this->analyst)->postJson("/api/v1/email-drafts/{$draft->uuid}/submit")->assertOk();
        $this->actingAs($this->reviewer)->postJson("/api/v1/email-drafts/{$draft->uuid}/review", ['decision' => 'approved'])->assertOk();
    }

    private function grantConsent(): void
    {
        $this->actingAs($this->reviewer);
        app(ComplianceService::class)->recordConsent(['email' => 'info@damario.example', 'purpose' => 'commercial_outreach', 'source' => 'Signed form at Rome food fair', 'obtained_at' => now()->subDay(), 'evidence' => 'Form #2026-118 archived in CRM']);
    }

    public function test_draft_is_created_from_template_with_variables_and_contact(): void
    {
        $draft = $this->openDraft();
        $this->assertSame('info@damario.example', $draft->to_email);
        $this->assertSame('Trattoria Da Mario: alcune osservazioni sul vostro sito web', $draft->subject);
        $this->assertStringContainsString('Giulia Bianchi', $draft->body_html);
        $this->assertStringNotContainsString('{{', $draft->body_html);
        $this->assertSame(1, $draft->versions()->count());
        $this->get("/emails/drafts/{$draft->uuid}/edit")->assertOk()->assertInertia(fn ($p) => $p->component('Outreach/Composer'));

        // Reopening returns the same open draft
        $this->get("/emails/compose/{$this->company->uuid}");
        $this->assertSame(1, EmailDraft::count());
    }

    public function test_editing_creates_versions_sanitizes_and_invalidates_approval(): void
    {
        $draft = $this->openDraft();
        $this->patchJson("/api/v1/email-drafts/{$draft->uuid}", ['subject' => 'Nuovo oggetto', 'body_html' => '<p>Testo<script>x</script></p>'])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame('<p>Testo</p>', $draft->fresh()->body_html);

        $this->approve($draft);
        $this->assertSame('approved', $draft->fresh()->status->value);

        $this->actingAs($this->analyst)->patchJson("/api/v1/email-drafts/{$draft->uuid}", ['body_html' => '<p>Changed after approval</p>'])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertNull($draft->fresh()->approved_version);

        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/versions/1/restore")->assertOk();
        $this->assertSame(4, $draft->fresh()->current_version);
        $res = $this->getJson("/api/v1/email-drafts/{$draft->uuid}");
        $res->assertOk();
        $res->assertJsonCount(4, 'data.versions');
    }

    public function test_review_rules_and_permissions(): void
    {
        $draft = $this->openDraft();
        $this->patchJson("/api/v1/email-drafts/{$draft->uuid}", ['subject' => 'Ciao {{unknown_var}}'])->assertOk();
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/submit")->assertUnprocessable()->assertJsonPath('code', 'unresolved_variables');
        $this->patchJson("/api/v1/email-drafts/{$draft->uuid}", ['subject' => 'Oggetto valido'])->assertOk();

        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/review", ['decision' => 'approved'])->assertForbidden(); // analysts cannot review
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/submit")->assertOk();

        $this->actingAs($this->reviewer);
        $this->patchJson("/api/v1/email-drafts/{$draft->uuid}", ['subject' => 'x'])->assertForbidden(); // reviewers cannot edit
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/review", ['decision' => 'changes_requested'])->assertUnprocessable()->assertJsonPath('code', 'comment_required');
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/review", ['decision' => 'changes_requested', 'comment' => 'Tone too direct'])->assertOk();
        $this->assertSame('changes_requested', $draft->fresh()->status->value);
        $this->assertDatabaseHas('email_approvals', ['decision' => 'changes_requested', 'comment' => 'Tone too direct', 'reviewer_id' => $this->reviewer->id]);
    }

    public function test_approval_without_legal_basis_blocks_sending(): void
    {
        $draft = $this->openDraft();
        $this->approve($draft);

        $draft->refresh();
        $this->assertSame('approved', $draft->status->value);
        $this->assertSame('contact_found', $draft->last_eligibility['status']);
        $this->assertSame($this->reviewer->id, $draft->approved_by);

        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertUnprocessable()->assertJsonPath('code', 'not_eligible');
        $this->assertSame(0, EmailDelivery::count());
    }

    public function test_without_legal_basis_requirement_approval_is_enough_to_send(): void
    {
        config(['compliance.require_legal_basis' => false]);
        Mail::fake();
        $draft = $this->openDraft();
        $this->approve($draft);
        $this->assertSame('eligible_for_sending', $draft->fresh()->status->value);

        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertStatus(202);
        Mail::assertSent(OutreachMail::class, fn (OutreachMail $m) => $m->hasTo('info@damario.example'));
        $this->assertSame('sent', $draft->fresh()->status->value);
    }

    public function test_without_legal_basis_requirement_opt_out_still_blocks(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $draft = $this->openDraft();
        app(ComplianceService::class)->recordOptOut('info@damario.example', 'Phone call');
        $this->approve($draft);
        $this->assertSame('opted_out', $draft->fresh()->status->value);
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertUnprocessable();
        $this->assertSame(0, EmailDelivery::count());
    }

    public function test_sending_requires_sender_details(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $draft = $this->openDraft();
        $this->approve($draft);
        // Sender data removed after approval: the send itself must refuse.
        app(SettingsRepository::class)->updateGroup('email', ['sender_company' => '']);
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertUnprocessable()->assertJsonPath('code', 'sender_details_missing');
        $this->assertSame(0, EmailDelivery::count());
    }

    public function test_recipient_country_without_reviewed_rule_blocks_sending(): void
    {
        config(['compliance.require_legal_basis' => false]);
        $this->company->update(['country' => 'PE']);
        $this->allowContact('PE', status: 'draft');
        $draft = $this->openDraft();
        $this->approve($draft);
        $draft->refresh();
        $this->assertSame('blocked', $draft->last_eligibility['status']);
        $this->assertStringContainsString('pending review', implode(' ', $draft->last_eligibility['reasons']));
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertUnprocessable()->assertJsonPath('code', 'not_eligible');
        $this->assertSame(0, EmailDelivery::count());
    }

    public function test_full_send_with_attachment_signature_and_unsubscribe(): void
    {
        Mail::fake();
        // Sender contact data has no defaults since LeadScope 2.0: the owner fills it in (Settings › Email).
        app(SettingsRepository::class)->updateGroup('email', [
            'footer_team' => 'Il team Solutiontec', 'footer_email' => 'info@solutiontec.it',
            'footer_phone' => '+39 06 456 658 57', 'always_bcc' => 'info@solutiontec.it',
        ]);
        $draft = $this->openDraft();
        $report = Report::create(['company_id' => $this->company->id, 'type' => 'website_analysis', 'title' => 'Report', 'language' => 'it', 'status' => 'ready', 'current_version' => 1]);
        Storage::disk('local')->put('reports/x/r-v1.pdf', "%PDF-1.4\n%fake but valid header\n");
        $version = $report->versions()->create(['version' => 1, 'data_snapshot' => [], 'file_path' => 'reports/x/r-v1.pdf', 'file_size' => 30, 'checksum' => str_repeat('a', 64), 'generated_at' => now()]);
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/attachments", ['report_version_id' => $version->id])->assertCreated();

        $this->grantConsent();
        $this->approve($draft);
        $this->assertSame('eligible_for_sending', $draft->fresh()->status->value);

        $this->actingAs($this->analyst)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertForbidden(); // only admins send
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertStatus(202);

        Mail::assertSent(OutreachMail::class, function (OutreachMail $mail) use ($draft) {
            $html = $mail->render();

            return $mail->hasTo('info@damario.example')
                && $mail->hasSubject('Trattoria Da Mario: alcune osservazioni sul vostro sito web')
                && str_contains($html, 'Giulia Bianchi<br')
                && str_contains($html, '/unsubscribe?')
                && str_contains($html, 'Il team Solutiontec')
                && str_contains($html, 'mailto:info@solutiontec.it')
                && str_contains($html, 'tel:+390645665857')
                && str_contains($html, '06 456 658 57')
                && $mail->hasBcc('info@solutiontec.it')
                && count($mail->attachments()) === 1
                && $mail->version->version === $draft->fresh()->current_version;
        });
        Mail::assertSentCount(1);
        $delivery = EmailDelivery::first();
        $this->assertSame(['sent', 1], [$delivery->status, $delivery->attempts]);
        $this->assertSame(['info@solutiontec.it'], $delivery->bcc); // internal copy recorded on the delivery
        // The lead now appears in the "Email sent" tab.
        $this->assertNotNull($this->company->fresh()->last_email_sent_at);
        $this->getJson('/api/v1/companies?preset=emailed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $this->company->uuid);
        $this->get('/leads/emailed')->assertOk()->assertInertia(fn ($p) => $p->where('preset', 'emailed')->where('presetCounts.emailed', 1));
        $this->assertSame('sent', $draft->fresh()->status->value);
        $this->assertSame(['queued', 'sending', 'sent'], $delivery->events()->pluck('event')->all());

        // No duplicate sends of the same version
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertUnprocessable();
        (new SendEmailJob($delivery->id))->handle(app(EmailSendingService::class));
        Mail::assertSentCount(1);
        $this->getJson('/api/v1/email-deliveries')->assertJsonPath('data.0.status', 'sent');
    }

    public function test_send_is_queued_on_emails_queue(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $this->grantConsent();
        $this->approve($draft);
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertStatus(202);
        Queue::assertPushedOn('emails', SendEmailJob::class);
        $this->assertSame('queued', $draft->fresh()->status->value);
    }

    public function test_eligibility_is_rechecked_right_before_sending(): void
    {
        Queue::fake();
        Mail::fake();
        $draft = $this->openDraft();
        $this->grantConsent();
        $this->approve($draft);
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send")->assertStatus(202);

        // The recipient opts out while the job is waiting in the queue
        app(ComplianceService::class)->recordOptOut('info@damario.example', 'reply');
        (new SendEmailJob(EmailDelivery::first()->id))->handle(app(EmailSendingService::class));

        Mail::assertNothingSent();
        $this->assertSame('suppressed', EmailDelivery::first()->status);
        $this->assertSame('opted_out', $draft->fresh()->status->value);
    }

    public function test_transport_failure_retries_then_fails_and_can_be_requeued(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $this->grantConsent();
        $this->approve($draft);
        $this->actingAs($this->admin)->postJson("/api/v1/email-drafts/{$draft->uuid}/send");
        $delivery = EmailDelivery::first();

        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('Connection refused by SMTP'));
        try {
            (new SendEmailJob($delivery->id))->handle(app(EmailSendingService::class));
            $this->fail('expected exception');
        } catch (\RuntimeException) {
        }
        $this->assertSame(['queued', 1], [$delivery->fresh()->status, $delivery->fresh()->attempts]);
        $this->assertContains('attempt_failed', $delivery->events()->pluck('event')->all());

        (new SendEmailJob($delivery->id))->failed(new \RuntimeException('Connection refused by SMTP'));
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame('failed', $draft->fresh()->status->value);

        (new RetryFailedEmailJob($delivery->id))->handle(app(EmailSendingService::class));
        $this->assertSame('queued', $delivery->fresh()->status);
        Queue::assertPushed(SendEmailJob::class, 2);
    }

    public function test_ai_assistant_generates_and_applies_new_version(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $uuid = $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant", ['action' => 'shorter', 'approach' => 'direct'])->assertStatus(202)->json('data.uuid');
        $ai = AiAnalysis::where('uuid', $uuid)->first();
        $this->assertSame($draft->uuid, $ai->context['draft_uuid']);
        $this->assertStringContainsString('<p>', $ai->context['current_draft']);

        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant/{$uuid}/apply")->assertUnprocessable()->assertJsonPath('code', 'not_ready');

        Http::fake(['api.anthropic.com/*' => Http::response(self::claudeMessage(self::aiEmail()))]);
        (new RunAiAnalysisJob($ai->id))->handle(app(AiAnalysisRunner::class));
        $this->assertSame('completed', $ai->fresh()->status->value);

        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant/{$uuid}/apply")->assertOk()->assertJsonPath('data.subject', 'Alcune osservazioni sul sito di Trattoria');
        $this->assertSame('ai:shorter', $draft->versions()->first()->change_source);
        // Fixed source notice (contact found on the website), never written by the AI.
        $body = $draft->fresh()->body_html;
        $this->assertTrue(str_contains($body, 'pubblicato sul vostro sito web') || str_contains($body, 'publicada en su sitio web'), $body);
    }

    public function test_new_ai_email_is_rewritten_by_the_marketing_review(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $uuid = $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant", ['action' => 'generate'])->assertStatus(202)->json('data.uuid');
        $ai = AiAnalysis::where('uuid', $uuid)->first();
        $this->assertTrue($ai->context['marketing_review']);
        $this->assertStringContainsString('Desarrollo de CRM', $ai->context['agency_services']); // Astra Nexus services (Settings › AI)

        $reviewed = ['subject' => 'Più clienti per Trattoria, con meno lavoro'] + self::aiEmail();
        Http::fakeSequence('api.anthropic.com/*')
            ->push(self::claudeMessage(self::aiEmail()))
            ->push(self::claudeMessage($reviewed));
        (new RunAiAnalysisJob($ai->id))->handle(app(AiAnalysisRunner::class));

        $requests = Http::recorded()->map(fn ($pair) => $pair[0]->data());
        $this->assertCount(2, $requests);
        $this->assertStringContainsString('sender_services', $requests[0]['messages'][0]['content']);
        $this->assertStringContainsString('email marketing strategist', json_encode($requests[1]['system']));
        $this->assertStringContainsString('draft_to_review', $requests[1]['messages'][0]['content']);
        $this->assertStringContainsString('Alcune osservazioni sul sito di Trattoria', $requests[1]['messages'][0]['content']);

        $ai->refresh();
        $this->assertSame('completed', $ai->status->value);
        $this->assertSame([4200, 1280], [$ai->input_tokens, $ai->output_tokens]);
        $this->assertSame('Alcune osservazioni sul sito di Trattoria', $ai->result->result['first_draft']['subject']);
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant/{$uuid}/apply")->assertOk()->assertJsonPath('data.subject', 'Più clienti per Trattoria, con meno lavoro');
    }

    public function test_invalid_marketing_review_falls_back_to_the_first_draft(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $uuid = $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant", ['action' => 'regenerate'])->json('data.uuid');
        Http::fakeSequence('api.anthropic.com/*')
            ->push(self::claudeMessage(self::aiEmail()))
            ->push(self::claudeMessage(self::aiEmail(' Scriveteci a commerciale@inventato.example')));
        $ai = AiAnalysis::where('uuid', $uuid)->first();
        (new RunAiAnalysisJob($ai->id))->handle(app(AiAnalysisRunner::class));

        $ai->refresh();
        $this->assertSame('completed', $ai->status->value);
        $this->assertSame('Abbiamo analizzato il vostro sito.', $ai->result->result['site_overview']);
        $this->assertArrayNotHasKey('first_draft', $ai->result->result);
        $this->assertStringContainsString('marketing review could not be applied', $ai->result->result['warnings'][0]);
    }

    public function test_marketing_review_is_skipped_when_disabled_or_for_edits(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        app(SettingsRepository::class)->updateGroup('ai', ['email_marketing_review' => false]);
        $generate = $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant", ['action' => 'generate'])->json('data.uuid');
        app(SettingsRepository::class)->updateGroup('ai', ['email_marketing_review' => true]);
        $shorter = $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant", ['action' => 'shorter'])->json('data.uuid');

        Http::fake(['api.anthropic.com/*' => Http::response(self::claudeMessage(self::aiEmail()))]);
        foreach ([$generate, $shorter] as $uuid) {
            (new RunAiAnalysisJob(AiAnalysis::where('uuid', $uuid)->value('id')))->handle(app(AiAnalysisRunner::class));
        }
        Http::assertSentCount(2);
    }

    public function test_ai_email_with_invented_contact_data_is_rejected(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $uuid = $this->postJson("/api/v1/email-drafts/{$draft->uuid}/assistant", ['action' => 'generate'])->json('data.uuid');
        Http::fake(['api.anthropic.com/*' => Http::response(self::claudeMessage(self::aiEmail(' Scriveteci a commerciale@inventato.example')))]);
        $ai = AiAnalysis::where('uuid', $uuid)->first();
        (new RunAiAnalysisJob($ai->id))->withFakeQueueInteractions()->handle(app(AiAnalysisRunner::class));
        $this->assertSame('failed', $ai->fresh()->status->value);
        $this->assertStringContainsString('inventato.example', $ai->fresh()->error_message);
    }

    public function test_spanish_is_the_default_language_and_seeding_is_additive(): void
    {
        config(['outreach.default_language' => 'es']);
        $this->seed(EmailTemplateSeeder::class); // idempotent: nothing duplicated
        $this->assertSame(3, EmailTemplate::where('language', 'es')->count());
        $this->assertSame(3, EmailTemplate::where('language', 'it')->count());

        $draft = $this->openDraft();
        $this->assertSame('es', $draft->language);
        $this->assertSame('Trattoria Da Mario: algunas observaciones sobre su sitio web', $draft->subject);
    }

    public function test_templates_crud_and_versioning(): void
    {
        $this->actingAs($this->analyst);
        $this->getJson('/api/v1/email-templates')->assertOk()->assertJsonCount(6, 'data'); // 3 es + 3 it
        $this->postJson('/api/v1/email-templates', ['name' => 'X', 'language' => 'it', 'category' => 'other', 'subject' => 'S', 'body_html' => '<p>B</p>'])->assertForbidden();

        $this->actingAs($this->admin);
        $uuid = $this->postJson('/api/v1/email-templates', ['name' => 'Nuovo', 'language' => 'it', 'category' => 'other', 'subject' => 'S', 'body_html' => '<p>B<script></script></p>'])->assertCreated()->json('data.uuid');
        $this->patchJson("/api/v1/email-templates/{$uuid}", ['body_html' => '<p>B2</p>'])->assertOk()->assertJsonPath('data.version', 2);
        $this->patchJson("/api/v1/email-templates/{$uuid}", ['active' => false])->assertOk()->assertJsonPath('data.version', 2);
        $this->get('/email-templates')->assertOk();
    }

    public function test_lists_by_box(): void
    {
        $draft = $this->openDraft();
        $this->getJson('/api/v1/email-drafts?box=drafts')->assertJsonCount(1, 'data')->assertJsonPath('meta.counts.drafts', 1);
        $this->postJson("/api/v1/email-drafts/{$draft->uuid}/submit")->assertOk();
        $this->getJson('/api/v1/email-drafts?box=review')->assertJsonCount(1, 'data');
        $this->get('/emails/review')->assertOk()->assertInertia(fn ($p) => $p->component('Outreach/Index')->where('box', 'review'));
    }

    public function test_generate_draft_writes_the_email_with_ai_and_applies_it_automatically(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(self::claudeMessage(self::aiEmail()))]);
        $draft = $this->openDraft()->fresh();

        $ai = AiAnalysis::firstOrFail();
        $this->assertTrue($ai->context['auto_apply']);
        $this->assertSame('completed', $ai->status->value);
        $this->assertSame('Alcune osservazioni sul sito di Trattoria', $draft->subject, 'the AI email replaced the template text');
        $this->assertSame('ai:generate', $draft->versions()->latest('version')->first()->change_source);
        $this->assertStringContainsString('Giulia Bianchi', $draft->body_html);
        $this->getJson("/api/v1/email-drafts/{$draft->uuid}")->assertJsonPath('data.pending_ai', null);

        // Reopening an existing draft does not generate again.
        $this->get("/emails/compose/{$this->company->uuid}");
        $this->assertSame(1, AiAnalysis::count());
    }

    public function test_auto_generation_never_overwrites_a_draft_edited_meanwhile(): void
    {
        Queue::fake();
        $draft = $this->openDraft();
        $ai = AiAnalysis::firstOrFail();
        $this->getJson("/api/v1/email-drafts/{$draft->uuid}")->assertJsonPath('data.pending_ai.uuid', $ai->uuid);
        $this->patchJson("/api/v1/email-drafts/{$draft->uuid}", ['subject' => 'Scritto a mano'])->assertOk();

        Http::fake(['api.anthropic.com/*' => Http::response(self::claudeMessage(self::aiEmail()))]);
        (new RunAiAnalysisJob($ai->id))->handle(app(AiAnalysisRunner::class));

        $this->assertSame('completed', $ai->fresh()->status->value, 'the proposal stays available to apply by hand');
        $this->assertSame('Scritto a mano', $draft->fresh()->subject);
    }

    public function test_without_ai_the_template_text_stays_with_a_real_signature(): void
    {
        config(['anthropic.api_key' => null]);
        app(SettingsRepository::class)->updateGroup('email', ['signature_html' => '']);
        Http::fake();
        $draft = $this->openDraft();
        $this->assertSame('Trattoria Da Mario: alcune osservazioni sul vostro sito web', $draft->subject);
        $this->assertStringContainsString('Giulia Bianchi<br />Solutiontec', $draft->body_html, 'signature falls back to sender name + company');
        $this->assertStringNotContainsString('{{signature}}', $draft->body_html);
    }
}
