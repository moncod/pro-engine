<?php

namespace App\Http\Controllers\Web;

use App\Domain\Assets\CreateAsset;
use App\Domain\Assets\ListAssets;
use App\Domain\Assets\UpdateAsset;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssetRequest;
use App\Models\Asset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AssetController extends Controller
{
    public function index(Request $request, ListAssets $assets): Response
    {
        $this->authorize('viewAny', Asset::class);

        return Inertia::render('Assets/Index', [
            'assets' => $assets->handle($request->user(), $request->string('filter')->value(), $request->integer('per_page', 20)),
            'filters' => ['filter' => $request->string('filter')->value()],
            'can' => ['create' => $request->user()->can('create', Asset::class)],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Asset::class);

        return Inertia::render('Assets/Form', ['asset' => null]);
    }

    public function store(AssetRequest $request, CreateAsset $create): RedirectResponse
    {
        $asset = $create->handle($request->user(), $request->assetData());

        return redirect()->route('assets.edit', $asset)->with('success', __('Asset created.'));
    }

    public function edit(Asset $asset): Response
    {
        $this->authorize('update', $asset);

        return Inertia::render('Assets/Form', ['asset' => $asset]);
    }

    public function update(AssetRequest $request, Asset $asset, UpdateAsset $update): RedirectResponse
    {
        $this->authorize('update', $asset);
        $update->handle($request->user(), $asset, $request->assetData());

        return back()->with('success', __('Asset updated.'));
    }
}
