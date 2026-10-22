<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assets\CreateAsset;
use App\Domain\Assets\ListAssets;
use App\Domain\Assets\UpdateAsset;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssetRequest;
use App\Models\Asset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssetController extends Controller
{
    public function index(Request $request, ListAssets $assets): JsonResponse
    {
        $this->authorize('viewAny', Asset::class);

        return response()->json(['data' => $assets->handle(
            $request->user(),
            $request->string('filter')->value(),
            $request->integer('per_page', 20),
        )]);
    }

    public function store(AssetRequest $request, CreateAsset $create): JsonResponse
    {
        $this->authorize('create', Asset::class);

        return response()->json(['data' => $create->handle($request->user(), $request->assetData())], 201);
    }

    public function show(Request $request, Asset $asset): JsonResponse
    {
        $this->authorize('view', $asset);

        return response()->json(['data' => $asset]);
    }

    public function update(AssetRequest $request, Asset $asset, UpdateAsset $update): JsonResponse
    {
        $this->authorize('update', $asset);

        return response()->json(['data' => $update->handle($request->user(), $asset, $request->assetData())]);
    }
}
