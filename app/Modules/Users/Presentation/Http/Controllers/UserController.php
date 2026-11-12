<?php

namespace App\Modules\Users\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Domain\Enums\Role;
use App\Modules\Users\Application\UserManagementService;
use App\Modules\Users\Domain\Models\User;
use App\Modules\Users\Presentation\Http\Requests\StoreUserRequest;
use App\Modules\Users\Presentation\Http\Requests\UpdateUserRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', User::class);

        return Inertia::render('Users/Index', [
            'users' => User::query()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role->value,
                'role_label' => __($u->role->label()),
                'is_active' => $u->is_active,
                'initials' => $u->initials(),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'created_at' => $u->created_at?->toIso8601String(),
            ]),
            'roles' => collect(Role::cases())->map(fn (Role $r) => ['value' => $r->value, 'label' => __($r->label())]),
        ]);
    }

    public function store(StoreUserRequest $request, UserManagementService $service): RedirectResponse
    {
        $service->create($request->validated());

        return back()->with('success', __('User created.'));
    }

    public function update(UpdateUserRequest $request, User $user, UserManagementService $service): RedirectResponse
    {
        $service->update($user, $request->validated(), $request->user());

        return back()->with('success', __('User updated.'));
    }
}
