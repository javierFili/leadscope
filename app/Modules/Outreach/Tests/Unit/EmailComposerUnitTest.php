<?php

namespace App\Modules\Outreach\Tests\Unit;

use App\Modules\AIAnalysis\Application\Definitions\EmailGenerationDefinition;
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
        app(SettingsRepository::class)->updateGroup('email', ['sender_name' => 'Ana Rojas', 'sender_company' => 'Astra Nexus']);
        $ai = ['subject' => 'S', 'site_overview' => 'SITIO', 'gdpr_issues' => 'GDPR', 'other_issues' => 'OTROS', 'findings' => [['text' => 'F1', 'evidence_ref' => 'x']], 'warnings' => []];
        $html = app(AiEmailAssistant::class)->format($ai, 'es', 'website')['body_html'];

        $this->assertSame(
            '<p>Buenos días, soy Ana Rojas de Astra Nexus.</p>'
            .'<p>Revisamos la información pública de su empresa y de su sitio web, y anotamos algunos puntos que se podrían mejorar.</p>'
            .'<p>SITIO</p><p>GDPR</p><p>OTROS</p><ul><li>F1</li></ul>'
            .'<p>Nos dedicamos a desarrollar soluciones digitales a medida para empresas.</p>'
            .'<p>¿Le interesaría conversar brevemente para ver si alguna de estas ideas le resulta útil?</p>'
            .'<p>Le escribimos a esta dirección porque está publicada en su sitio web. Si prefiere no recibir más mensajes nuestros, puede darse de baja con el enlace al final de este correo.</p>'
            ."<p>Un cordial saludo,<br>\nAna Rojas<br>\nAstra Nexus</p>",
            $html,
        );

        // Without GDPR issues the paragraph is skipped; Italian uses its own fixed texts; unknown language → Spanish.
        $it = app(AiEmailAssistant::class)->format(['gdpr_issues' => ''] + $ai, 'it', 'manual')['body_html'];
        $this->assertStringNotContainsString('GDPR', $it);
        $this->assertStringStartsWith('<p>Buongiorno, sono Ana Rojas della Astra Nexus.</p>', $it);
        $this->assertStringContainsString('come contatto professionale', $it);
        $this->assertStringContainsString('directorio público', app(AiEmailAssistant::class)->format($ai, 'xx', 'google_places')['body_html']);
    }

    public function test_fixed_texts_make_no_unmeasured_claims(): void
    {
        foreach (EmailGenerationDefinition::FIXED_TEXTS as $language => $texts) {
            $all = json_encode($texts, JSON_UNESCAPED_UNICODE);
            $this->assertDoesNotMatchRegularExpression('/frenando|crecimiento|crescita|facturación|fatturato|growth|revenue|holding back/iu', $all, $language);
        }
        $definition = new EmailGenerationDefinition;
        $this->assertSame('4.0.0', $definition->version());
        $this->assertStringContainsString('NOT a default offer', $definition->systemPrompt());
        $this->assertStringNotContainsString('frenando su crecimiento', $definition->systemPrompt().$definition->refinementSystemPrompt());
    }
}
