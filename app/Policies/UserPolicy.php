<?php

namespace App\Policies;

use App\Models\User;

/**
 * Who may manage users inside an account (audit finding S2).
 *
 * - Owners manage every user of their account.
 * - Non-owners may list users and edit their own profile only.
 * - Only owners may grant or revoke the owner role, and never their own
 *   (an owner demoting themselves could leave the account with no owner).
 * - Nobody may delete their own account (same lock-out reason).
 *
 * Cross-account access is already impossible: route-model binding only
 * resolves users of the authenticated user's account (see
 * App\Models\Concerns\ResolvesRouteBindingWithinAccount).
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function create(User $actor): bool
    {
        return $actor->owner;
    }

    public function update(User $actor, User $user): bool
    {
        return $this->sameAccount($actor, $user) && ($actor->owner || $actor->is($user));
    }

    public function changeOwnerFlag(User $actor, User $user): bool
    {
        return $this->sameAccount($actor, $user) && $actor->owner && ! $actor->is($user);
    }

    public function delete(User $actor, User $user): bool
    {
        return $this->sameAccount($actor, $user) && $actor->owner && ! $actor->is($user);
    }

    public function restore(User $actor, User $user): bool
    {
        return $this->sameAccount($actor, $user) && $actor->owner;
    }

    private function sameAccount(User $actor, User $user): bool
    {
        return (int) $actor->account_id === (int) $user->account_id;
    }
}
