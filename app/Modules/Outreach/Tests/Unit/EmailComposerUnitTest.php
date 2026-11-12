<?php

namespace App\Modules\Outreach\Tests\Unit;

use App\Modules\Outreach\Application\AiEmailAssistant;
use App\Modules\Outreach\Application\EmailHtmlSanitizer;
use App\Modules\Outreach\Domain\Enums\EmailStatus;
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
            'subject' => ' Oggetto ', 'greeting' => 'Gentile <b>Team</b>,', 'introduction' => "riga1\nriga2", 'main_message' => 'msg',
            'findings' => [['text' => 'LCP 4,8 s', 'evidence_ref' => 'x']], 'value_proposition' => 'vp', 'call_to_action' => 'cta',
            'closing' => 'Cordiali saluti,', 'signature' => "[Nome]\n[Azienda]", 'warnings' => [],
        ]);
        $this->assertSame('Oggetto', $f['subject']);
        $this->assertStringContainsString('Gentile &lt;b&gt;Team&lt;/b&gt;', $f['body_html']);
        $this->assertStringContainsString('riga1<br>', $f['body_html']);
        $this->assertStringContainsString('<ul><li>LCP 4,8 s</li></ul>', $f['body_html']);
    }
}
