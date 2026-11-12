<?php

namespace App\Modules\Users\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Users\Console\CreateAdministratorCommand;
use App\Modules\Users\Domain\Models\User;
use App\Modules\Users\Policies\UserPolicy;

class UsersServiceProvider extends ModuleServiceProvider
{
    protected array $policies = [User::class => UserPolicy::class];

    protected function moduleName(): string
    {
        return 'Users';
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdministratorCommand::class]);
        }
    }
}
