<?php

namespace App\Modules\Users\Console;

use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdministratorCommand extends Command
{
    protected $signature = 'users:create-admin {email} {--name=Administrator} {--password= : If omitted a random password is generated and printed once}';

    protected $description = 'Create (or promote) an administrator account';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $password = (string) ($this->option('password') ?: Str::password(16, symbols: false));

        $validator = Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email'],
            'password' => ['required', 'min:10'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['email' => $email], [
            'name' => (string) $this->option('name'),
            'password' => $password,
            'role' => Role::Administrator,
            'is_active' => true,
        ]);

        $this->info("Administrator ready: {$user->email}");
        if (! $this->option('password')) {
            $this->warn("Generated password (shown only once): {$password}");
        }

        return self::SUCCESS;
    }
}
