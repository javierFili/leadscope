<?php

namespace App\Modules\Users\Policies;

use App\Modules\Users\Domain\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission('users.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermission('users.manage');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.manage');
    }

    /** An administrator cannot deactivate or demote themselves (avoids lock-out). */
    public function changeAccess(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.manage') && $actor->id !== $target->id;
    }
}
