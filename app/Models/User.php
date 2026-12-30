<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = ['password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime'];

    /** @return list<string> */
    public function abilities(): array
    {
        return config("permissions.roles.{$this->role}", []);
    }

    public function allows(string $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }
}
