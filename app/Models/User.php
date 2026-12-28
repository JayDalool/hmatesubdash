<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'granted_permissions' => 'array',
            'revoked_permissions' => 'array',
        ];
    }

    // role, granted_permissions and revoked_permissions are left out of $fillable on purpose:
    // the profile form fills users from request data, so only UserController sets them.

    public static function roles(): array
    {
        return config('permissions.roles');
    }

    public static function allPermissions(): array
    {
        return array_keys(config('permissions.permissions'));
    }

    public static function rolePermissions(string $role): array
    {
        $permissions = config("permissions.roles.$role.permissions", []);

        return in_array('*', $permissions, true) ? static::allPermissions() : $permissions;
    }

    /** The role's permissions plus this user's grants, minus this user's revocations. */
    public function effectivePermissions(): array
    {
        if ($this->isDisabled()) {
            return [];
        }

        $permissions = array_merge(
            static::rolePermissions($this->role ?? config('permissions.default_role')),
            $this->granted_permissions ?? []
        );

        $permissions = array_diff($permissions, $this->revoked_permissions ?? []);

        return array_values(array_intersect(static::allPermissions(), $permissions));
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->effectivePermissions(), true);
    }

    public function isDisabled(): bool
    {
        return $this->role === 'disabled';
    }

    public function roleLabel(): string
    {
        return config("permissions.roles.{$this->role}.label", $this->role ?? '');
    }
}
