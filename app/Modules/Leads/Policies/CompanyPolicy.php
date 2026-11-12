<?php

namespace App\Modules\Leads\Policies;

use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Users\Domain\Models\User;

class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('leads.view');
    }

    public function view(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('leads.create');
    }

    public function update(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.update');
    }

    public function changeStatus(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.update');
    }

    public function delete(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.delete');
    }

    public function favorite(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.favorite');
    }

    public function addNote(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.notes');
    }

    public function manageContacts(User $user, Company $company): bool
    {
        return $user->hasPermission('leads.update');
    }
}
