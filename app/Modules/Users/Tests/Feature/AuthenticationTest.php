<?php

namespace App\Modules\Users\Tests\Feature;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Login'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->getJson('/api/v1/companies')->assertUnauthorized();
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password-1'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-1']);
        $this->post('/login', ['email' => $user->email, 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'secret-password-1']);
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_only_administrators_manage_users(): void
    {
        $this->actingAsRole(Role::Analyst);
        $this->get('/users')->assertForbidden();
        $this->post('/users', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Password123', 'role' => 'analyst'])->assertForbidden();

        $this->actingAsRole(Role::Administrator);
        $this->get('/users')->assertOk();
        $this->post('/users', ['name' => 'New Reviewer', 'email' => 'rev@example.com', 'password' => 'Password123', 'role' => 'reviewer'])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'rev@example.com', 'role' => 'reviewer']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created']);
    }

    public function test_administrator_cannot_demote_themselves(): void
    {
        $admin = $this->actingAsRole(Role::Administrator);
        $this->patch("/users/{$admin->id}", ['role' => 'analyst'])->assertSessionHas('error');
        $this->assertSame(Role::Administrator, $admin->fresh()->role);
    }
}
