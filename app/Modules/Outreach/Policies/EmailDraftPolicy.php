<?php

namespace App\Modules\Outreach\Policies;

use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Users\Domain\Models\User;

class EmailDraftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('emails.view');
    }

    public function view(User $user, EmailDraft $draft): bool
    {
        return $user->hasPermission('emails.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('emails.create');
    }

    public function update(User $user, EmailDraft $draft): bool
    {
        return $user->hasPermission('emails.update');
    }

    public function submit(User $user, EmailDraft $draft): bool
    {
        return $user->hasPermission('emails.submit');
    }

    public function review(User $user, EmailDraft $draft): bool
    {
        return $user->hasPermission('emails.review');
    }

    public function send(User $user, EmailDraft $draft): bool
    {
        return $user->hasPermission('emails.send');
    }
}
