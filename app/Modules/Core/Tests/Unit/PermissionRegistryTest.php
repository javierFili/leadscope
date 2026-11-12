<?php

namespace App\Modules\Core\Tests\Unit;

use App\Modules\Core\Application\Services\PermissionRegistry;
use PHPUnit\Framework\TestCase;

class PermissionRegistryTest extends TestCase
{
    private function registry(): PermissionRegistry
    {
        return new PermissionRegistry([
            'roles' => ['administrator' => ['*'], 'analyst' => ['leads.view', 'unknown.permission'], 'reviewer' => ['emails.review']],
            'all' => ['leads.view', 'emails.review', 'settings.manage'],
        ]);
    }

    public function test_administrator_wildcard_expands_to_every_permission(): void
    {
        $this->assertSame(['leads.view', 'emails.review', 'settings.manage'], $this->registry()->forRole('administrator'));
    }

    public function test_unknown_permissions_in_role_map_are_ignored(): void
    {
        $this->assertSame(['leads.view'], $this->registry()->forRole('analyst'));
    }

    public function test_role_checks(): void
    {
        $r = $this->registry();
        $this->assertTrue($r->roleHas('reviewer', 'emails.review'));
        $this->assertFalse($r->roleHas('reviewer', 'settings.manage'));
        $this->assertFalse($r->roleHas('nonexistent', 'leads.view'));
    }
}
