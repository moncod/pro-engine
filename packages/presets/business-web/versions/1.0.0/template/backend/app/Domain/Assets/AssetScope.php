<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class AssetScope
{
    /** @return Builder<Asset> */
    public function visibleTo(User $user): Builder
    {
        $query = Asset::query();

        return $user->can('assets.view-all')
            ? $query
            : $query->where('province_id', $user->province_id);
    }
}
