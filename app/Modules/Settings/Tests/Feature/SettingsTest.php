<?php

namespace App\Modules\Settings\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_updates_settings_and_secrets_are_never_returned(): void
    {
        $this->actingAsRole(Role::Administrator);
        $page = $this->get('/settings')->assertOk();
        $page->assertInertia(fn ($p) => $p->component('Settings/Index')->where('secrets.ANTHROPIC_API_KEY', true)->where('values.ai.model', 'claude-opus-5-5'));
        $this->assertStringNotContainsString('test-anthropic-key', $page->getContent());

        $this->patch('/settings/ai', ['model' => 'claude-sonnet-5-5', 'effort' => 'high', 'max_tokens' => 12000])->assertSessionHas('success');
        $this->assertSame('claude-sonnet-5-5', settings('ai.model'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);

        $this->patch('/settings/ai', ['model' => 'gpt-4'])->assertSessionHasErrors('model');
        $this->patch('/settings/email', ['signature_html' => '<p>Firma<script>x</script></p>'])->assertSessionHas('success');
        $this->assertSame('<p>Firma</p>', settings('email.signature_html'));
        $this->patch('/settings/unknown', [])->assertNotFound();
    }

    public function test_non_admins_cannot_change_settings(): void
    {
        $this->actingAsRole(Role::Reviewer);
        $this->get('/settings')->assertForbidden();
        $this->patch('/settings/ai', ['model' => 'claude-haiku-5-5'])->assertForbidden();
    }
}
