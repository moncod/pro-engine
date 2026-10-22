<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class ListAssets
{
    public function __construct(private readonly AssetScope $scope) {}

    /** @return LengthAwarePaginator<int, Asset> */
    public function handle(User $user, ?string $filter, int $perPage = 20): LengthAwarePaginator
    {
        $filter = trim((string) $filter);

        return $this->scope->visibleTo($user)
            ->when($filter !== '', fn (Builder $query) => $query->where(
                fn (Builder $item) => $item->where('name', 'ilike', '%'.$filter.'%')
                    ->orWhere('asset_code', 'ilike', '%'.$filter.'%'),
            ))
            ->orderBy('name')
            ->paginate(min(max($perPage, 1), 100))
            ->withQueryString();
    }
}
