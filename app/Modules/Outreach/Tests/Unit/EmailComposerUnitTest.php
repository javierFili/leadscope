<?php

namespace App\Modules\Outreach\Tests\Unit;

use App\Modules\Outreach\Application\AiEmailAssistant;
use App\Modules\Outreach\Application\EmailHtmlSanitizer;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
use App\Modules\Settings\Application\SettingsRepository;
use Tests\TestCase;

class EmailComposerUnitTest extends TestCase
{
    public function test_sanitizer_strips_dangerous_html(): void
    {
        $clean = (new EmailHtmlSanitizer)->clean('<p onclick="x()">Ciao <strong>Mario</strong><script>alert(1)</script></p><img src=x onerror=alert(1)><a href="javascript:alert(1)">bad</a><a href="https://ok.example">ok</a><iframe src="https://evil"></iframe><style>p{}</style>');
        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('<img', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('iframe', $clean);
        $this->assertStringContainsString('<strong>Mario</strong>', $clean);
        $this->assertStringContainsString('href="https://ok.example"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    public function test_html_to_text(): void
    {
        $this->assertSame("Ciao\n\n- uno\n\n- due", (new EmailHtmlSanitizer)->toText('<p>Ciao</p><ul><li>uno</li><li>due</li></ul>'));
    }

    public function test_status_machine(): void
    {
        $this->assertTrue(EmailStatus::Draft->canTransitionTo(EmailStatus::PendingReview));
        $this->assertFalse(EmailStatus::Draft->canTransitionTo(EmailStatus::Queued));
        $this->assertFalse(EmailStatus::Approved->canTransitionTo(EmailStatus::Queued), 'approval alone never allows sending');
        $this->assertTrue(EmailStatus::EligibleForSending->canTransitionTo(EmailStatus::Queued));
        $this->assertSame([], EmailStatus::Sent->allowedTransitions());
        $this->assertFalse(EmailStatus::Sending->isEditable());
        $this->assertTrue(EmailStatus::ChangesRequested->isEditable());
    }

    public function test_ai_result_is_formatted_with_escaping(): void
    {
        $f = app(AiEmailAssistant::class)->format([
            'subject' => ' Oggetto ', 'site_overview' => "Il sito <b>X</b>\nriga2", 'gdpr_issues' => '', 'other_issues' => 'altro',
            'findings' => [['text' => 'LCP 4,8 s', 'evidence_ref' => 'x']], 'warnings' => [],
        ]);
        $this->assertSame('Oggetto', $f['subject']);
        $this->assertStringContainsString('Il sito &lt;b&gt;X&lt;/b&gt;<br>', $f['body_html']);
        $this->assertStringContainsString('<p>altro</p><ul><li>LCP 4,8 s</li></ul>', $f['body_html']);
    }

    public function test_email_follows_the_fixed_structure_with_static_texts(): void
    {
        app(SettingsRepository::class)->updateGroup('email', ['sender_name' => 'Francesco G', 'sender_company' => 'Solutiontec']);
        $ai = ['subject' => 'S', 'site_overview' => 'SITO', 'gdpr_issues' => 'GDPR', 'other_issues' => 'ALTRO', 'findings' => [['text' => 'F1', 'evidence_ref' => 'x']], 'warnings' => []];
        $html = app(AiEmailAssistant::class)->format($ai, 'it')['body_html'];

        $this->assertSame(
            '<p>Buongiorno, sono Francesco G della Solutiontec.</p>'
            .'<p>Vi scriviamo per informarvi che abbiamo riscontrato alcuni problemi che stanno frenando la vostra crescita.</p>'
            .'<p>SITO</p><p>GDPR</p><p>ALTRO</p><ul><li>F1</li></ul>'
            .'<p>Siamo esperti in soluzioni digitali per aumentare clienti e fatturato. Crediamo che la vostra attività abbia un forte potenziale, ma ci sono alcuni aspetti che ne stanno frenando la crescita.</p>'
            .'<p>Vi interesserebbe fare una breve conversazione per capire quali di queste idee potrebbero essere utili per la vostra attività?</p>'
            ."<p>Un saluto cordiale,<br>\nFrancesco G<br>\nSolutiontec</p>",
            $html,
        );

        // Without GDPR issues the paragraph is skipped; Spanish uses its own fixed texts.
        $es = app(AiEmailAssistant::class)->format(['gdpr_issues' => ''] + $ai, 'es')['body_html'];
        $this->assertStringNotContainsString('GDPR', $es);
        $this->assertStringStartsWith('<p>Buenos días, soy Francesco G de Solutiontec.</p>', $es);
    }
}
