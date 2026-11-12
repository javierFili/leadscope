<?php

namespace App\Modules\Core\Domain\Contracts;

interface HasPermissions
{
    public function hasPermission(string $permission): bool;

    /** @return list<string> */
    public function permissions(): array;
}
