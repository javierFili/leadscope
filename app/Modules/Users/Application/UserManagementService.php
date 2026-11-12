<?php

namespace App\Modules\Users\Application;

use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UserManagementService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, email: string, password: string, role: string} $data */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create($data + ['is_active' => true]);
            $this->audit->record('user.created', 'user', $user->id, [], Arr::only($data, ['name', 'email', 'role']));

            return $user;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, array $data, User $actor): User
    {
        $changesAccess = (isset($data['role']) && $data['role'] !== $user->role->value)
            || (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== $user->is_active);

        if ($changesAccess && $actor->id === $user->id) {
            throw new BusinessRuleException('You cannot change your own role or deactivate your own account.');
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        return DB::transaction(function () use ($user, $data) {
            $old = Arr::only($user->toArray(), ['name', 'email', 'role', 'is_active']);
            $user->update($data);
            $this->audit->record('user.updated', 'user', $user->id, $old, Arr::only($user->fresh()->toArray(), ['name', 'email', 'role', 'is_active']) + (isset($data['password']) ? ['password' => 'changed'] : []));

            return $user;
        });
    }
}
