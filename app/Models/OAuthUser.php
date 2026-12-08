<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * A users row as seen by Passport's OAuth guard (MCP clients).
 *
 * User keeps Sanctum's HasApiTokens for the existing API tokens. Passport's trait
 * defines the same method names with incompatible signatures, so it cannot live on
 * User or a subclass of it. Use $this->id to load anything user-scoped.
 */
class OAuthUser extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;

    protected $table = 'users';

    protected $hidden = ['password', 'remember_token'];
}
