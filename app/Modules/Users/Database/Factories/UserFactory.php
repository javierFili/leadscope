<?php

namespace App\Modules\Users\Database\Factories;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Analyst,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function administrator(): static
    {
        return $this->state(['role' => Role::Administrator]);
    }

    public function analyst(): static
    {
        return $this->state(['role' => Role::Analyst]);
    }

    public function reviewer(): static
    {
        return $this->state(['role' => Role::Reviewer]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
