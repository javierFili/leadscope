<?php

namespace App\Modules\Users\Domain\Models;

use App\Modules\Core\Application\Services\PermissionRegistry;
use App\Modules\Core\Domain\Contracts\HasPermissions;
use App\Modules\Core\Domain\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements HasPermissions
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active', 'locale'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && app(PermissionRegistry::class)->roleHas($this->role->value, $permission);
    }

    public function permissions(): array
    {
        return $this->is_active ? app(PermissionRegistry::class)->forRole($this->role->value) : [];
    }

    public function isAdministrator(): bool
    {
        return $this->role === Role::Administrator;
    }

    public function initials(): string
    {
        return Str::upper(collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }
}
