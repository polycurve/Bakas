<?php

namespace App\Policies;

use App\Models\User;

/**
 * Administrator account-management policy (no grade privileges).
 *
 * Applied by AdminUserController; other BAKAS resources are query-builder /
 * stored-procedure enforced — see docs/implementation/AUTHORIZATION.md for the
 * documented equivalent and defense-in-depth matrix.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role_code === 'ADMINISTRATOR';
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->role_code === 'ADMINISTRATOR';
    }

    public function create(User $actor): bool
    {
        return $actor->role_code === 'ADMINISTRATOR';
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->role_code === 'ADMINISTRATOR';
    }

    public function resetMfa(User $actor, User $target): bool
    {
        return $actor->role_code === 'ADMINISTRATOR';
    }
}
