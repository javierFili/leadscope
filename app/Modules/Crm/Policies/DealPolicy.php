<?php

namespace App\Modules\Crm\Policies;

use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Users\Domain\Models\User;

class DealPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('crm.view');
    }

    public function view(User $user, Deal $deal): bool
    {
        return $user->hasPermission('crm.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crm.manage');
    }

    public function update(User $user, Deal $deal): bool
    {
        return $user->hasPermission('crm.manage');
    }

    public function delete(User $user, Deal $deal): bool
    {
        return $user->hasPermission('crm.manage');
    }
}
