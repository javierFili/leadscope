<?php

namespace Tests;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Safety net: destructive test traits must never touch a non-testing database.
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (config('database.default') !== 'sqlite' && ! str_ends_with($database, '_testing')) {
            throw new RuntimeException("Refusing to run tests against database [$database].");
        }

        // No real provider credits are ever consumed by the test-suite.
        Http::preventStrayRequests();
    }

    protected function userWithRole(Role $role, array $attributes = []): User
    {
        return User::factory()->create(['role' => $role] + $attributes);
    }

    protected function actingAsRole(Role $role, array $attributes = []): User
    {
        $user = $this->userWithRole($role, $attributes);
        $this->actingAs($user);

        return $user;
    }
}
