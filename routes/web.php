<?php

use App\Domain\Access\WorkspaceAuthorizer;
use App\Domain\Dashboard\DashboardData;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    if ($request->user() !== null) {
        return redirect()->route('dashboard');
    }

    return Inertia::render('Welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request, DashboardData $dashboard) {
        $workspaces = $request->user()->workspaces()->get(['workspaces.id', 'workspaces.name']);
        $data = $dashboard->forProjects(Project::query()
            ->whereHas('workspace.members', fn ($query) => $query->whereKey($request->user()->getKey()))
            ->with('workspace:id,name')
            ->latest()
            ->get(['id', 'workspace_id', 'name', 'description', 'status', 'draft_version', 'created_at', 'updated_at']));

        return Inertia::render('Dashboard', [
            'workspaces' => $workspaces,
            'projects' => $data['projects'],
            'summary' => $data['summary'],
        ]);
    })->name('dashboard');

    Route::get('projects/{project}', function (Request $request, Project $project) {
        abort_unless(
            $project->workspace()->whereHas('members', fn ($query) => $query->whereKey($request->user()->getKey()))->exists(),
            404,
        );

        return Inertia::render('ProjectWorkspace', [
            'project' => $project->load('workspace:id,name'),
            'currentUserRoles' => app(WorkspaceAuthorizer::class)->roles($request->user(), $project->workspace_id),
        ]);
    })->name('projects.show');
});

require __DIR__.'/settings.php';
