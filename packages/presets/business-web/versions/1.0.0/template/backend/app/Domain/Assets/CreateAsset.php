<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateAsset
{
    /** @param array{asset_code:string,name:string,description?:string|null,acquired_on?:string|null} $data */
    public function handle(User $actor, array $data): Asset
    {
        return DB::transaction(function () use ($actor, $data): Asset {
            $asset = Asset::query()->create([...$data, 'province_id' => $actor->province_id]);
            activity('assets')->causedBy($actor)->performedOn($asset)
                ->withProperties(['asset_code' => $asset->asset_code])->log('asset.created');

            return $asset;
        });
    }
}
