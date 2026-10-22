<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssetRequest;
use App\Models\Asset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssetController extends Controller
{
    private function visible(Request $request): Builder
    {
        $query = Asset::query();

        return $request->user()->role === 'admin' ? $query : $query->where('province_id', $request->user()->province_id);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->visible($request);
        if ($filter = $request->string('filter')->trim()->value()) {
            $query->where(fn (Builder $item) => $item->where('name', 'ilike', "%{$filter}%")->orWhere('asset_code', 'ilike', "%{$filter}%"));
        }

        return response()->json(['data' => $query->orderBy('name')->paginate(20)]);
    }

    public function show(Request $request, Asset $asset): JsonResponse
    {
        abort_unless($this->visible($request)->whereKey($asset)->exists(), 404);

        return response()->json(['data' => $asset]);
    }

    public function store(AssetRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['province_id'] = $request->user()->province_id;

        return response()->json(['data' => Asset::query()->create($data)], 201);
    }

    public function update(AssetRequest $request, Asset $asset): JsonResponse
    {
        abort_unless($this->visible($request)->whereKey($asset)->exists(), 404);
        $asset->update($request->validated());

        return response()->json(['data' => $asset]);
    }
}
