<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Access\WorkspaceCapability;
use App\Domain\Generation\PresetRegistry;
use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PresetController extends Controller
{
    public function __construct(private readonly WorkspaceAuthorizer $authorizer, private readonly PresetRegistry $presets) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizer->authorizeProject($request->user(), $project, WorkspaceCapability::Read);
        $data = collect($this->presets->all())->map(fn (array $manifest): array => [
            'id' => $manifest['id'], 'display_name' => $manifest['display_name'],
            'version' => $manifest['version'], 'lifecycle' => $manifest['lifecycle'],
            'application_family' => $manifest['application_family'], 'platforms' => $manifest['platforms'],
            'languages' => $manifest['languages'], 'stack' => $manifest['stack'], 'capabilities' => $manifest['capabilities'],
            'ordinary_generation_enabled' => $manifest['live_verification']['ordinary_generation_enabled'],
            'verification_status' => $manifest['live_verification']['status'],
            'is_default' => $manifest['id'] === config('presets.default.id') && $manifest['version'] === config('presets.default.version'),
        ])->values()->all();

        return response()->json(['data' => $data]);
    }
}
