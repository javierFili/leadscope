<?php

namespace App\Modules\Core\Application\Services;

class PermissionRegistry
{
    /** @param array{roles: array<string, list<string>>, all: list<string>} $config */
    public function __construct(private readonly array $config) {}

    /** @return list<string> */
    public function all(): array
    {
        return $this->config['all'];
    }

    /** @return list<string> */
    public function forRole(string $role): array
    {
        $granted = $this->config['roles'][$role] ?? [];

        return in_array('*', $granted, true) ? $this->all() : array_values(array_intersect($granted, $this->all()));
    }

    public function roleHas(string $role, string $permission): bool
    {
        return in_array($permission, $this->forRole($role), true);
    }
}
