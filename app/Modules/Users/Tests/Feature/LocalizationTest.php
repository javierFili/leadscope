<?php

namespace App\Modules\Users\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Core\Support\Translatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_switch_language_via_session(): void
    {
        $this->post('/locale', ['locale' => 'it'])->assertRedirect();
        $this->assertSame('it', session('locale'));

        $this->get('/login')->assertInertia(fn ($page) => $page
            ->where('locale', 'it')
            ->has('locales.es')->has('locales.it')->has('locales.en'));
    }

    public function test_user_language_is_persisted_and_applied(): void
    {
        $user = $this->actingAsRole(Role::Administrator);

        $this->post('/locale', ['locale' => 'es'])->assertRedirect();
        $this->assertSame('es', $user->fresh()->locale);

        $this->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('locale', 'es')
            ->where('auth.user.role_label', 'Administrador'));
    }

    public function test_user_preference_wins_over_session(): void
    {
        $this->actingAsRole(Role::Analyst, ['locale' => 'it']);

        $this->withSession(['locale' => 'es'])->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('locale', 'it')->where('auth.user.role_label', 'Analista'));
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->post('/locale', ['locale' => 'de'])->assertSessionHasErrors('locale');
        $this->assertNull(session('locale'));
    }

    public function test_stored_templates_render_in_each_language(): void
    {
        $value = Translatable::make('Weights must add up to 100 (currently :sum).', ['sum' => 90]);

        $this->assertSame('Weights must add up to 100 (currently 90).', Translatable::render($value, 'en'));
        $this->assertStringContainsString('90', Translatable::render($value, 'es'));
        $this->assertNotSame(Translatable::render($value, 'en'), Translatable::render($value, 'es'));
        $this->assertNotSame(Translatable::render($value, 'es'), Translatable::render($value, 'it'));
    }
}
