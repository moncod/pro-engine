<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;

final class AssetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('assets.view');
    }

    public function view(User $user, Asset $asset): bool
    {
        return $user->can('assets.view')
            && ($user->can('assets.view-all') || $user->province_id === $asset->province_id);
    }

    public function create(User $user): bool
    {
        return $user->can('assets.create') && $user->province_id !== null;
    }

    public function update(User $user, Asset $asset): bool
    {
        return $user->can('assets.update')
            && ($user->can('assets.view-all') || $user->province_id === $asset->province_id);
    }
}
