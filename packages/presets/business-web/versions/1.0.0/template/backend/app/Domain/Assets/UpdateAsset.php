<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateAsset
{
    /** @param array{asset_code:string,name:string,description?:string|null,acquired_on?:string|null} $data */
    public function handle(User $actor, Asset $asset, array $data): Asset
    {
        return DB::transaction(function () use ($actor, $asset, $data): Asset {
            $asset->update($data);
            activity('assets')->causedBy($actor)->performedOn($asset)
                ->withProperties(['asset_code' => $asset->asset_code])->log('asset.updated');

            return $asset->refresh();
        });
    }
}
