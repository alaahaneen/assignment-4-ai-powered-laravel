<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Route-model binding that only resolves records belonging to the
 * authenticated user's account (trashed records included, so they
 * can still be restored).
 *
 * A record from another account resolves to 404 — the same response
 * as a non-existent ID — so IDs of other tenants cannot be probed.
 * Without an authenticated user nothing resolves (fail closed).
 */
trait ResolvesRouteBindingWithinAccount
{
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $accountId = Auth::user()?->account_id;

        abort_if($accountId === null, 404);

        return $this->newQuery()
            ->withTrashed()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->where($this->qualifyColumn('account_id'), $accountId)
            ->firstOrFail();
    }
}
