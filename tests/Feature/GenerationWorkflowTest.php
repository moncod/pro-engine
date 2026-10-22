<?php

use App\Domain\Generation\BuildWorkerClient;
use App\Domain\Generation\GenerationBaseRenderer;
use App\Domain\Generation\GenerationImportService;
use App\Domain\Generation\GenerationPlanner;
use App\Domain\Generation\GenerationRepairCoordinator;
use App\Domain\Generation\GenerationSourceArchive;
use App\Domain\Generation\GenerationTaskRunner;
use App\Domain\Generation\GenerationVerifier;
use App\Domain\Generation\GenerationWorkflowDispatcher;
use App\Domain\Generation\ImpactAnalyzer;
use App\Domain\Generation\PresetInputFactory;
use App\Domain\Generation\ThreeWayRegenerator;
use App\Domain\ProjectSpec\GenerationConfiguration;
use App\Domain\ProjectSpec\ProjectSpecService;
use App\Domain\ProjectSpec\UiConfiguration;
use App\Jobs\ProvisionGenerationPreview;
use App\Jobs\RunGenerationTask;
use App\Jobs\VerifyMergedGeneration;
use App\Models\GenerationArtifact;
use App\Models\GenerationAttempt;
use App\Models\GenerationDispatch;
use App\Models\GenerationImport;
use App\Models\GenerationPreview;
use App\Models\ProjectSpecDraft;
use App\Models\Requirement;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

test('base rendering publishes an incomplete private archive idempotently', function () {
    ['user' => $user, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');

    $renderer = app(GenerationBaseRenderer::class);
    $artifact = $renderer->render($run->id);
    $duplicate = $renderer->render($run->id);

    expect($duplicate->id)->toBe($artifact->id)
        ->and($artifact->status)->toBe('partial_incomplete')
        ->and($artifact->evidence['generated_execution'])->toBe('not_run')
        ->and($run->tasks()->where('key', 'render-base')->sole()->status)->toBe('completed');
    Storage::disk('private')->assertExists($artifact->storage_key);

    $temporary = tempnam(sys_get_temp_dir(), 'tor2build-test-');
    file_put_contents($temporary, Storage::disk('private')->get($artifact->storage_key));
    $zip = new ZipArchive;
    expect($zip->open($temporary))->toBeTrue()
        ->and($zip->locateName('backend/composer.lock'))->not->toBeFalse()
        ->and($zip->locateName('web/package-lock.json'))->not->toBeFalse()
        ->and($zip->locateName('.env'))->toBeFalse();
    $zip->close();
    unlink($temporary);
});

test('ordinary generation and portable export apply the exact approved top navigation layout', function () {
    ['run' => $run] = ordinaryGenerationWorkflowContext();
    Storage::fake('private');

    expect($run->mode)->toBe('ordinary')
        ->and($run->manifest['layout_preset'])->toBe([
            'surface' => 'web_portal',
            'id' => 'top-navigation',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'ordinary',
            'evidence' => 'passed',
        ]);

    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect($source->read($base, 'web/src/layout-presets/top-navigation/TopNavigationShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0/src/TopNavigationShell.vue')))
        ->and($source->read($base, 'web/src/layouts/AppLayout.vue'))
        ->toContain('TopNavigationShell', 'buildTopNavigation');

    $base->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $base->fresh(), []);
    $generatedManifest = json_decode($source->read($export, 'generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($export->status)->toBe('verified')
        ->and($export->evidence['manifest']['verification'])->toBe('passed')
        ->and($source->read($export, 'web/src/layout-presets/top-navigation/TopNavigationShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-portal/top-navigation/versions/1.0.0/src/TopNavigationShell.vue')))
        ->and($generatedManifest['layout_preset'])->toBe($run->manifest['layout_preset']);
});

test('ordinary generation and portable export apply the exact approved compact sidebar layout', function () {
    ['run' => $run] = ordinaryCompactSidebarWorkflowContext();
    Storage::fake('private');

    expect($run->mode)->toBe('ordinary')
        ->and($run->manifest['layout_preset'])->toBe([
            'surface' => 'web_administration',
            'id' => 'compact-sidebar',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'ordinary',
            'evidence' => 'passed',
        ]);

    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect($source->read($base, 'web/src/layout-presets/compact-sidebar/CompactSidebarShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0/src/CompactSidebarShell.vue')))
        ->and($source->read($base, 'web/src/layouts/AppLayout.vue'))
        ->toContain('CompactSidebarShell', 'buildCompactSidebarNavigation');

    $base->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $base->fresh(), []);
    $generatedManifest = json_decode($source->read($export, 'generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($export->status)->toBe('verified')
        ->and($export->evidence['manifest']['verification'])->toBe('passed')
        ->and($source->read($export, 'web/src/layout-presets/compact-sidebar/CompactSidebarShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0/src/CompactSidebarShell.vue')))
        ->and($generatedManifest['layout_preset'])->toBe($run->manifest['layout_preset']);
});

test('ordinary generation and portable export apply the exact approved business sidebar layout', function () {
    ['run' => $run] = ordinaryBusinessSidebarWorkflowContext();
    Storage::fake('private');

    expect($run->mode)->toBe('ordinary')
        ->and($run->manifest['layout_preset'])->toBe([
            'surface' => 'web_administration',
            'id' => 'business-sidebar',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'ordinary',
            'evidence' => 'passed',
        ]);

    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect($source->read($base, 'web/src/layout-presets/business-sidebar/BusinessSidebarShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/src/BusinessSidebarShell.vue')))
        ->and($source->read($base, 'web/src/layouts/AppLayout.vue'))
        ->toContain('BusinessSidebarShell', 'buildBusinessSidebarNavigation');

    $base->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $base->fresh(), []);
    $generatedManifest = json_decode($source->read($export, 'generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($export->status)->toBe('verified')
        ->and($export->evidence['manifest']['verification'])->toBe('passed')
        ->and($source->read($export, 'web/src/layout-presets/business-sidebar/BusinessSidebarShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/src/BusinessSidebarShell.vue')))
        ->and($generatedManifest['layout_preset'])->toBe($run->manifest['layout_preset']);
});

test('ordinary generation and portable export apply the exact approved sidebar workspace layout', function () {
    ['run' => $run] = ordinarySidebarWorkspaceWorkflowContext();
    Storage::fake('private');

    expect($run->mode)->toBe('ordinary')
        ->and($run->manifest['layout_preset'])->toBe([
            'surface' => 'web_portal',
            'id' => 'sidebar-workspace',
            'version' => '1.0.0',
            'lifecycle' => 'supported',
            'validation_scope' => 'ordinary',
            'evidence' => 'passed',
        ]);

    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect($source->read($base, 'web/src/layout-presets/sidebar-workspace/SidebarWorkspaceShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0/src/SidebarWorkspaceShell.vue')))
        ->and($source->read($base, 'web/src/layouts/AppLayout.vue'))
        ->toContain('SidebarWorkspaceShell', 'buildSidebarWorkspaceNavigation');

    $base->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $base->fresh(), []);
    $generatedManifest = json_decode($source->read($export, 'generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($export->status)->toBe('verified')
        ->and($export->evidence['manifest']['verification'])->toBe('passed')
        ->and($source->read($export, 'web/src/layout-presets/sidebar-workspace/SidebarWorkspaceShell.vue'))
        ->toBe((string) file_get_contents(base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0/src/SidebarWorkspaceShell.vue')))
        ->and($generatedManifest['layout_preset'])->toBe($run->manifest['layout_preset']);
});

test('ordinary generation and portable export apply the exact approved adaptive bottom mobile layout', function () {
    ['run' => $run] = ordinaryAdaptiveBottomWorkflowContext();
    Storage::fake('private');

    $binding = [
        'surface' => 'flutter_mobile',
        'id' => 'adaptive-bottom-navigation',
        'version' => '1.0.0',
        'lifecycle' => 'supported',
        'validation_scope' => 'ordinary_approved',
        'evidence' => 'passed',
    ];
    expect($run->mode)->toBe('ordinary')
        ->and($run->manifest['layout_presets'])->toContain($binding)
        ->and($run->manifest['template_tree_hash'])->toMatch('/^[a-f0-9]{64}$/');

    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect($source->read($base, 'mobile/lib/src/navigation/adaptive_bottom_shell.dart'))
        ->toBe((string) file_get_contents(base_path(
            'packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0/src/mobile/lib/src/navigation/adaptive_bottom_shell.dart',
        )))
        ->and($source->read($base, 'mobile/openapi.json'))
        ->toBe($source->read($base, 'backend/openapi.json'));

    $base->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $base->fresh(), []);
    $generatedManifest = json_decode($source->read($export, 'generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($export->status)->toBe('verified')
        ->and($export->evidence['manifest']['verification'])->toBe('passed')
        ->and($generatedManifest['layout_presets'])->toContain($binding)
        ->and($source->read($export, 'mobile/lib/src/navigation/adaptive_bottom_shell.dart'))
        ->toBe((string) file_get_contents(base_path(
            'packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0/src/mobile/lib/src/navigation/adaptive_bottom_shell.dart',
        )));
});

test('ordinary generation and portable export apply the exact approved adaptive drawer mobile layout', function () {
    ['run' => $run] = ordinaryAdaptiveBottomWorkflowContext('adaptive-drawer-navigation');
    Storage::fake('private');

    $binding = [
        'surface' => 'flutter_mobile',
        'id' => 'adaptive-drawer-navigation',
        'version' => '1.0.0',
        'lifecycle' => 'supported',
        'validation_scope' => 'ordinary_approved',
        'evidence' => 'passed',
    ];
    expect($run->mode)->toBe('ordinary')
        ->and($run->manifest['layout_presets'])->toContain($binding)
        ->and($run->manifest['template_tree_hash'])->toMatch('/^[a-f0-9]{64}$/');

    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect($source->read($base, 'mobile/lib/src/navigation/adaptive_drawer_shell.dart'))
        ->toBe((string) file_get_contents(base_path(
            'packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0/src/mobile/lib/src/navigation/adaptive_drawer_shell.dart',
        )))
        ->and(array_column($source->files($base), 'path'))
        ->not->toContain('mobile/lib/src/navigation/adaptive_bottom_shell.dart')
        ->and($source->read($base, 'mobile/openapi.json'))
        ->toBe($source->read($base, 'backend/openapi.json'));

    $base->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $base->fresh(), []);
    $generatedManifest = json_decode($source->read($export, 'generation-manifest.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($export->status)->toBe('verified')
        ->and($export->evidence['manifest']['verification'])->toBe('passed')
        ->and($generatedManifest['layout_presets'])->toContain($binding)
        ->and($source->read($export, 'mobile/lib/src/navigation/adaptive_drawer_shell.dart'))
        ->toBe((string) file_get_contents(base_path(
            'packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0/src/mobile/lib/src/navigation/adaptive_drawer_shell.dart',
        )));
});

test('ordinary generation preserves independently selected administration portal and mobile layouts', function () {
    ['run' => $run] = ordinaryAdaptiveBottomWorkflowContext('top-navigation', true);
    Storage::fake('private');

    expect($run->manifest['layout_presets'])->toHaveCount(3)
        ->and(array_column($run->manifest['layout_presets'], 'id'))->toBe([
            'adaptive-drawer-navigation',
            'business-sidebar',
            'top-navigation',
        ]);

    $artifact = app(GenerationBaseRenderer::class)->render($run->id);
    $source = app(GenerationSourceArchive::class);
    expect(array_column($source->files($artifact), 'path'))->toContain(
        'web/src/layout-presets/business-sidebar/BusinessSidebarShell.vue',
        'web/src/layout-presets/top-navigation/TopNavigationShell.vue',
        'mobile/lib/src/navigation/adaptive_drawer_shell.dart',
    )
        ->and($source->read($artifact, 'web/src/layouts/AppLayout.vue'))
        ->toContain('CompositeSurfaceLayout', 'AdministrationLayout', 'PortalLayout')
        ->and($source->read($artifact, 'web/src/layouts/AdministrationLayout.vue'))
        ->toContain('BusinessSidebarShell')
        ->and($source->read($artifact, 'web/src/layouts/PortalLayout.vue'))
        ->toContain('TopNavigationShell');

    $artifact->update(['status' => 'verified']);
    $run->update(['status' => 'completed']);
    $export = $source->export($run->fresh(), $artifact->fresh(), []);
    $exportManifest = json_decode(
        $source->read($export, 'generation-manifest.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    expect($export->status)->toBe('verified')
        ->and($exportManifest['layout_presets'])->toBe($run->manifest['layout_presets'])
        ->and($source->read($export, 'web/src/layouts/AppLayout.vue'))
        ->toContain('CompositeSurfaceLayout');
});

test('durable dispatch recovery is deduplicated and enqueues only ready tasks', function () {
    ['run' => $run] = generationWorkflowContext();
    Queue::fake();
    $dispatcher = app(GenerationWorkflowDispatcher::class);

    expect(GenerationDispatch::query()->count())->toBe(1)
        ->and($dispatcher->recover())->toBe(1);
    Queue::assertPushed(RunGenerationTask::class, 1);

    $dispatcher->enqueueReady($run->id);
    expect(GenerationDispatch::query()->count())->toBe(1);
    $run->tasks()->where('key', 'render-base')->update(['status' => 'completed']);
    $dispatcher->enqueueReady($run->id);
    expect(GenerationDispatch::query()->count())->toBe(2)
        ->and(GenerationDispatch::query()->whereHas('task', fn ($query) => $query->where('key', 'domain-api'))->exists())->toBeTrue();
});

test('duplicate queue delivery cannot publish a second base attempt', function () {
    ['run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    $dispatch = GenerationDispatch::query()->sole();
    $job = new RunGenerationTask($dispatch->id);

    $job->handle(app(GenerationBaseRenderer::class), app(GenerationTaskRunner::class), app(GenerationVerifier::class), app(GenerationRepairCoordinator::class), app(GenerationWorkflowDispatcher::class));
    $job->handle(app(GenerationBaseRenderer::class), app(GenerationTaskRunner::class), app(GenerationVerifier::class), app(GenerationRepairCoordinator::class), app(GenerationWorkflowDispatcher::class));

    expect($dispatch->fresh()->status)->toBe('completed')
        ->and($run->tasks()->where('key', 'render-base')->sole()->attempts()->count())->toBe(1)
        ->and(GenerationArtifact::query()->count())->toBe(1)
        ->and(GenerationDispatch::query()->count())->toBe(2);
});

test('build worker preparation stages only the scoped archive and lease', function () {
    ['run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    app(GenerationBaseRenderer::class)->render($run->id);
    $task = $run->tasks()->where('key', 'domain-api')->sole();
    $attempt = GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'attempt' => 1,
        'status' => 'running', 'provider' => 'openai', 'model' => 'configured', 'lease_expires_at' => now()->addMinutes(10)]);
    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake(['https://worker.invalid/v1/runs' => Http::response(['data' => ['status' => 'ready']], 201)]);

    app(BuildWorkerClient::class)->prepare($run->fresh(), $attempt, str_repeat('l', 32));

    Http::assertSent(fn ($request): bool => $request->url() === 'https://worker.invalid/v1/runs'
        && $request['run_id'] === $run->id && $request['workspace_id'] === $run->workspace_id
        && $request['attempt_id'] === $attempt->id && $request['lease_token'] === str_repeat('l', 32)
        && hash('sha256', base64_decode($request['source_archive_base64'], true)) === $request['source_sha256']
        && ! str_contains($request->body(), 'OPENAI_API_KEY'));
});

test('build worker checkpoints generated source and resumes the latest archive in a fresh sandbox', function () {
    ['run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    app(GenerationBaseRenderer::class)->render($run->id);
    $task = $run->tasks()->where('key', 'domain-api')->sole();
    $attempt = GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id, 'attempt' => 1,
        'status' => 'running', 'provider' => 'openai', 'model' => 'configured', 'lease_expires_at' => now()->addMinutes(10)]);
    $bytes = 'PK resumable generated source';
    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake([
        'https://worker.invalid/v1/runs/snapshot' => Http::response(['data' => [
            'archive_base64' => base64_encode($bytes), 'sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes),
        ]]),
        'https://worker.invalid/v1/runs' => Http::response(['data' => ['status' => 'ready']], 201),
    ]);

    $checkpoint = app(BuildWorkerClient::class)->checkpoint($run->fresh(), $task, $attempt, str_repeat('l', 32), 'completed');
    app(BuildWorkerClient::class)->prepare($run->fresh(), $attempt, str_repeat('n', 32));

    expect($checkpoint->kind)->toBe('source-checkpoint')
        ->and($checkpoint->status)->toBe('stage_complete')
        ->and(Storage::disk('private')->get($checkpoint->storage_key))->toBe($bytes);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://worker.invalid/v1/runs'
        && $request['force_recreate'] === true
        && base64_decode($request['source_archive_base64'], true) === $bytes);
});

test('verification failures schedule at most two bounded repair loops', function () {
    ['run' => $run] = generationWorkflowContext();
    $coordinator = app(GenerationRepairCoordinator::class);
    $verify = $run->tasks()->where('key', 'verify')->sole();
    $failedAttempt = fn ($task) => GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $task->id,
        'attempt' => 1, 'status' => 'failed', 'provider' => 'verification', 'model' => 'allowlisted-commands',
        'redacted_log' => [['tool' => 'run_command', 'command_id' => 'backend_test', 'status' => 'failed']]]);
    $attempt = $failedAttempt($verify);
    $verify->update(['status' => 'failed', 'active_attempt_id' => $attempt->id]);
    $run->tasks()->where('key', 'integrate')->update(['status' => 'completed']);
    $run->update(['status' => 'failed']);

    expect($coordinator->afterVerificationFailure($run->id, $verify->id))->toBeTrue();
    $retry = $run->tasks()->where('key', 'verify-repair-1')->sole();
    $attempt = $failedAttempt($retry);
    $retry->update(['status' => 'failed', 'active_attempt_id' => $attempt->id]);
    $run->update(['status' => 'failed']);
    expect($coordinator->afterVerificationFailure($run->id, $retry->id))->toBeTrue();
    $last = $run->tasks()->where('key', 'verify-repair-2')->sole();
    $attempt = $failedAttempt($last);
    $last->update(['status' => 'failed', 'active_attempt_id' => $attempt->id]);
    $run->update(['status' => 'failed']);

    expect($coordinator->afterVerificationFailure($run->id, $last->id))->toBeFalse()
        ->and($run->fresh()->repairs_used)->toBe(2)
        ->and($run->tasks()->where('stage', 'repair')->count())->toBe(2)
        ->and($run->tasks()->where('stage', 'repair')->sum('step_budget'))->toBe(46)
        ->and($run->tasks()->where('key', 'like', 'verify-repair-%')->sum('step_budget'))->toBe(24);
});

test('successful verification promotes the exact checkpoint before completing the run', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    $run->tasks()->update(['status' => 'completed']);
    $verify = $run->tasks()->where('key', 'verify')->sole();
    $attempt = GenerationAttempt::query()->create([
        'generation_run_id' => $run->id,
        'generation_task_id' => $verify->id,
        'attempt' => 1,
        'status' => 'completed',
        'provider' => 'verification',
        'model' => 'allowlisted-commands',
        'cost_status' => 'measured',
        'finished_at' => now(),
    ]);
    $verify->update(['active_attempt_id' => $attempt->id]);
    $checkpoint = GenerationArtifact::query()->create([
        'generation_run_id' => $run->id,
        'generation_task_id' => $verify->id,
        'generation_attempt_id' => $attempt->id,
        'kind' => 'source-checkpoint',
        'storage_key' => "generation-runs/{$run->id}/checkpoints/verified.zip",
        'sha256' => str_repeat('a', 64),
        'bytes' => 10,
        'status' => 'stage_complete',
        'evidence' => ['task' => 'verify', 'outcome' => 'completed'],
    ]);

    app(GenerationRepairCoordinator::class)->afterVerificationSuccess($run->id, $verify->id);

    expect($run->fresh()->status)->toBe('completed')
        ->and($checkpoint->fresh()->status)->toBe('verified')
        ->and($checkpoint->fresh()->evidence['verification'])->toBe('passed')
        ->and($checkpoint->fresh()->evidence['verification_task_id'])->toBe($verify->id);

    $this->actingAs($user)
        ->getJson("/api/projects/{$project->id}/generation-runs")
        ->assertOk()
        ->assertJsonPath('data.0.artifacts.0.kind', 'source-checkpoint')
        ->assertJsonPath('data.0.artifacts.0.status', 'verified');
});

test('verification can reuse a cancelled repair pair after a pre-dispatch failure', function () {
    ['run' => $run] = generationWorkflowContext();
    $run->tasks()->where('key', 'integrate')->update(['status' => 'completed']);
    $verify = $run->tasks()->where('key', 'verify')->sole();
    $attempt = GenerationAttempt::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $verify->id,
        'attempt' => 1, 'status' => 'failed', 'provider' => 'verification', 'model' => 'allowlisted-commands',
        'redacted_log' => [['tool' => 'run_command', 'command_id' => 'backend_test', 'status' => 'failed']]]);
    $verify->update(['status' => 'failed', 'active_attempt_id' => $attempt->id]);
    $repair = $run->tasks()->create(['key' => 'repair-1', 'stage' => 'repair', 'status' => 'cancelled', 'depends_on' => ['integrate'],
        'requirement_ids' => [], 'input_artifacts' => [], 'permitted_paths' => [], 'allowed_tools' => [], 'expected_outputs' => [],
        'acceptance_criteria' => [], 'step_budget' => 1, 'time_budget_seconds' => 1, 'token_budget' => 1, 'position' => 90]);
    GenerationDispatch::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $repair->id,
        'status' => 'cancelled', 'available_at' => now(), 'finished_at' => now()]);
    $run->tasks()->create(['key' => 'verify-repair-1', 'stage' => 'verify', 'status' => 'cancelled', 'depends_on' => ['repair-1'],
        'requirement_ids' => [], 'input_artifacts' => [], 'permitted_paths' => [], 'allowed_tools' => [], 'expected_outputs' => [],
        'acceptance_criteria' => [], 'step_budget' => 1, 'time_budget_seconds' => 1, 'token_budget' => 0, 'position' => 91]);
    $run->update(['status' => 'failed']);

    expect(app(GenerationRepairCoordinator::class)->afterVerificationFailure($run->id, $verify->id))->toBeTrue()
        ->and($run->fresh()->repairs_used)->toBe(1)
        ->and($run->tasks()->where('key', 'repair-1')->sole()->status)->toBe('planned')
        ->and($run->tasks()->where('key', 'verify-repair-1')->sole()->status)->toBe('planned')
        ->and(GenerationDispatch::query()->where('generation_task_id', $repair->id)->sole()->status)->toBe('pending');
});

test('generation status and incomplete downloads are scoped to the project', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    $artifact = app(GenerationBaseRenderer::class)->render($run->id);
    $attempt = GenerationAttempt::query()->findOrFail($artifact->generation_attempt_id);
    $attempt->update([
        'status' => 'failed',
        'provider' => 'verification',
        'model' => 'allowlisted-commands',
        'cost_status' => 'measured',
        'redacted_log' => [['command_id' => 'backend_test', 'status' => 'failed']],
        'failure' => ['code' => 'verification_failed'],
    ]);
    GenerationArtifact::query()->create([
        'generation_run_id' => $run->id,
        'generation_task_id' => $artifact->generation_task_id,
        'generation_attempt_id' => $artifact->generation_attempt_id,
        'kind' => 'source-checkpoint',
        'storage_key' => "generation-runs/{$run->id}/checkpoints/internal.zip",
        'sha256' => str_repeat('a', 64),
        'bytes' => 10,
        'status' => 'stage_complete',
    ]);
    $this->actingAs($user);

    $this->getJson("/api/projects/{$project->id}/generation-runs")
        ->assertOk()->assertJsonPath('data.0.tasks.0.key', 'render-base')
        ->assertJsonPath('data.0.preview.status', 'unavailable')
        ->assertJsonPath('data.0.preview.reason_code', 'preview_runtime_required')
        ->assertJsonCount(1, 'data.0.artifacts')
        ->assertJsonPath('data.0.artifacts.0.kind', 'base-source')
        ->assertJsonMissingPath('data.0.tasks.0.attempts.0.redacted_log')
        ->assertJsonMissing(['preset_input']);
    $this->getJson("/api/projects/{$project->id}/generation-runs/{$run->id}/attempts/{$attempt->id}")
        ->assertOk()
        ->assertJsonPath('data.redacted_log.0.command_id', 'backend_test')
        ->assertJsonPath('data.failure.code', 'verification_failed');
    $run->update(['status' => 'completed']);
    $this->getJson("/api/projects/{$project->id}/generation-runs")
        ->assertOk()->assertJsonPath('data.0.preview.status', 'available')
        ->assertJsonPath('data.0.preview.reason_code', 'preview_can_start');
    $this->get("/api/projects/{$project->id}/generation-runs/{$run->id}/artifacts/{$artifact->id}")
        ->assertOk()->assertHeader('X-TOR2Build-Completeness', 'incomplete');

    $other = $project->workspace->projects()->create(['name' => 'Other']);
    $this->getJson("/api/projects/{$other->id}/generation-runs/{$run->id}/attempts/{$attempt->id}")->assertNotFound();
    $this->get("/api/projects/{$other->id}/generation-runs/{$run->id}/artifacts/{$artifact->id}")->assertNotFound();
});

test('a verified run provisions and stops a scoped expiring preview in the background', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    Queue::fake();
    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $checkpoint = GenerationArtifact::query()->create([
        'generation_run_id' => $run->id,
        'generation_task_id' => $base->generation_task_id,
        'generation_attempt_id' => $base->generation_attempt_id,
        'kind' => 'source-checkpoint',
        'storage_key' => $base->storage_key,
        'sha256' => $base->sha256,
        'bytes' => $base->bytes,
        'status' => 'stage_complete',
    ]);
    $run->update(['status' => 'completed']);

    $response = $this->actingAs($user)
        ->postJson("/api/projects/{$project->id}/generation-runs/{$run->id}/preview")
        ->assertAccepted()
        ->assertJsonPath('data.status', 'provisioning');
    $preview = GenerationPreview::query()->findOrFail($response->json('data.id'));
    expect($preview->generation_artifact_id)->toBe($checkpoint->id)
        ->and($preview->expires_at->isFuture())->toBeTrue()
        ->and($preview->access_token)->toHaveLength(64)
        ->and($preview->credentials['email'])->toBe('admin@example.test')
        ->and($preview->credentials['password'])->toHaveLength(24)
        ->and(DB::table('generation_previews')->where('id', $preview->id)->value('credentials'))
        ->not->toContain($preview->credentials['password']);
    Queue::assertPushed(ProvisionGenerationPreview::class, fn ($job): bool => $job->previewId === $preview->id);

    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake(["https://worker.invalid/v1/previews/{$preview->id}/stop" => Http::response(['data' => ['status' => 'stopped']])]);
    $this->postJson("/api/projects/{$project->id}/generation-runs/{$run->id}/previews/{$preview->id}/stop")
        ->assertOk()->assertJsonPath('data.status', 'stopped');
    expect($preview->fresh()->status)->toBe('stopped')
        ->and($preview->fresh()->url)->toBeNull()
        ->and($preview->fresh()->access_token)->toBeNull();
});

test('preview provisioning retries and persists a bounded worker diagnostic after final failure', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    $artifact = app(GenerationBaseRenderer::class)->render($run->id);
    $preview = GenerationPreview::query()->create([
        'workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'generation_run_id' => $run->id, 'generation_artifact_id' => $artifact->id,
        'created_by' => $user->id, 'status' => 'provisioning',
        'access_token' => str_repeat('p', 64),
        'credentials' => ['email' => 'admin@example.test', 'password' => str_repeat('a', 24)],
        'source_sha256' => $artifact->sha256, 'expires_at' => now()->addMinutes(15),
    ]);
    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake(['https://worker.invalid/v1/previews' => Http::response([
        'error' => ['code' => 'invalid_job', 'message' => 'Preview frontend production build failed: npm exited with code 1.'],
    ], 422)]);
    $job = new ProvisionGenerationPreview($preview->id);

    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([10, 30]);
    try {
        $job->handle(app(BuildWorkerClient::class));
        $this->fail('Expected the worker diagnostic to raise an exception.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain('Preview frontend production build failed');
        $job->failed($exception);
    }

    $failure = $preview->fresh()->failure;
    expect($preview->fresh()->status)->toBe('failed')
        ->and($preview->fresh()->access_token)->toBeNull()
        ->and($failure['code'])->toBe('preview_provisioning_failed')
        ->and($failure['diagnostic'])->toContain('Preview frontend production build failed')
        ->and($failure['attempts'])->toBe(3);
});

test('an editor can retry only the failed task in a generation run', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    Queue::fake();
    app(GenerationBaseRenderer::class)->render($run->id);
    GenerationDispatch::query()->whereHas('task', fn ($query) => $query->where('key', 'render-base'))
        ->update(['status' => 'completed', 'finished_at' => now()]);
    $dispatcher = app(GenerationWorkflowDispatcher::class);
    $dispatcher->enqueueReady($run->id);
    $task = $run->tasks()->where('key', 'domain-api')->sole();
    $task->update(['status' => 'failed', 'active_attempt_id' => null]);
    $run->update(['status' => 'failed', 'failure' => ['code' => 'step_budget_exhausted']]);
    GenerationDispatch::query()->where('generation_task_id', $task->id)->update(['status' => 'failed', 'failure' => ['code' => 'step_budget_exhausted']]);

    $this->actingAs($user)
        ->postJson("/api/projects/{$project->id}/generation-runs/{$run->id}/retry")
        ->assertAccepted()
        ->assertJsonPath('data.task', 'domain-api');

    expect($run->fresh()->status)->toBe('waiting')
        ->and($run->fresh()->failure)->toBeNull()
        ->and($run->fresh()->step_budget)->toBe(250)
        ->and($task->fresh()->status)->toBe('waiting')
        ->and($task->fresh()->step_budget)->toBe(66)
        ->and(GenerationDispatch::query()->where('generation_task_id', $task->id)->sole()->status)->toBe('queued');
    Queue::assertPushed(RunGenerationTask::class, 1);
});

test('retry selects the latest failed repair instead of an earlier failed verification task', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Queue::fake();
    $verify = $run->tasks()->where('key', 'verify')->sole();
    $verify->update(['status' => 'failed']);
    $repair = $run->tasks()->create(['key' => 'repair-1', 'stage' => 'repair', 'status' => 'failed', 'depends_on' => ['integrate'],
        'requirement_ids' => [], 'input_artifacts' => [], 'permitted_paths' => ['backend/**'], 'allowed_tools' => ['read_file', 'write_file'],
        'expected_outputs' => [], 'acceptance_criteria' => [], 'step_budget' => 12, 'time_budget_seconds' => 600, 'token_budget' => 6000, 'position' => 90]);
    GenerationDispatch::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $repair->id,
        'status' => 'failed', 'available_at' => now(), 'failure' => ['code' => 'step_budget_exhausted']]);
    $run->update(['status' => 'failed', 'failure' => ['code' => 'step_budget_exhausted']]);

    $this->actingAs($user)
        ->postJson("/api/projects/{$project->id}/generation-runs/{$run->id}/retry")
        ->assertAccepted()
        ->assertJsonPath('data.task', 'repair-1');

    expect($verify->fresh()->status)->toBe('failed')
        ->and($repair->fresh()->status)->toBe('waiting')
        ->and($repair->fresh()->step_budget)->toBe(22);
});

test('source viewer and portable export remain scoped secret-free and explicitly incomplete', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $checkpointBytes = replaceZipFile(Storage::disk('private')->get($base->storage_key), 'README.md', fn (string $_): string => "# Generated checkpoint\n");
    $checkpointKey = "generation-runs/{$run->id}/checkpoints/test.zip";
    Storage::disk('private')->put($checkpointKey, $checkpointBytes);
    GenerationArtifact::query()->create(['generation_run_id' => $run->id, 'generation_task_id' => $base->generation_task_id,
        'generation_attempt_id' => $base->generation_attempt_id, 'kind' => 'source-checkpoint', 'storage_key' => $checkpointKey,
        'sha256' => hash('sha256', $checkpointBytes), 'bytes' => strlen($checkpointBytes), 'status' => 'stage_complete']);
    $this->actingAs($user);

    $this->getJson("/api/projects/{$project->id}/generation-runs/{$run->id}/source?path=README.md")
        ->assertOk()->assertJsonPath('data.path', 'README.md')->assertJsonPath('data.content', "# Generated checkpoint\n");
    $this->getJson("/api/projects/{$project->id}/generation-runs/{$run->id}/source?path=../.env")->assertUnprocessable();
    $response = $this->postJson("/api/projects/{$project->id}/generation-runs/{$run->id}/exports", ['document_artifact_ids' => []])
        ->assertCreated()->assertJsonPath('data.status', 'partial_incomplete');
    $artifact = GenerationArtifact::query()->findOrFail($response->json('data.id'));
    expect($artifact->evidence['manifest']['verification'])->toBe('not_run')
        ->and($artifact->evidence['manifest']['generation_configuration_hash'])->toBe($run->manifest['generation_configuration_hash'])
        ->and($artifact->evidence['manifest'])->not->toHaveKey('provider')
        ->and(app(GenerationSourceArchive::class)->read($artifact, 'README.md'))->toBe("# Generated checkpoint\n");
    $files = collect(app(GenerationSourceArchive::class)->files($artifact))->pluck('path');
    expect($files)->toContain('EXPORT-MANIFEST.json', 'CONFORMANCE-REPORT.json', 'CONFORMANCE-REPORT.md', 'KNOWN-LIMITATIONS.md', 'backend/composer.lock', 'web/package-lock.json')
        ->and($files)->not->toContain('backend/.env');
    $conformance = json_decode(app(GenerationSourceArchive::class)->read($artifact, 'CONFORMANCE-REPORT.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($conformance['artifact_revision'])->toBe($artifact->evidence['base_source_sha256'])
        ->and($conformance['generation_configuration_hash'])->toBe($run->manifest['generation_configuration_hash'])
        ->and($conformance['overall_status'])->toBe('NOT RUN')
        ->and(collect($conformance['checks'])->pluck('status'))->toContain('NOT RUN');

    $other = $project->workspace->projects()->create(['name' => 'Other source']);
    $this->getJson("/api/projects/{$other->id}/generation-runs/{$run->id}/source")->assertNotFound();
});

test('a preview finishing after revocation cannot republish its url', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    $artifact = app(GenerationBaseRenderer::class)->render($run->id);
    $preview = GenerationPreview::query()->create([
        'workspace_id' => $project->workspace_id, 'project_id' => $project->id,
        'generation_run_id' => $run->id, 'generation_artifact_id' => $artifact->id,
        'created_by' => $user->id, 'status' => 'provisioning',
        'access_token' => str_repeat('p', 64),
        'credentials' => ['email' => 'admin@example.test', 'password' => str_repeat('a', 24)],
        'source_sha256' => $artifact->sha256, 'expires_at' => now()->addMinutes(15),
    ]);
    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake(function ($request) use ($preview) {
        if (str_ends_with($request->url(), '/v1/previews')) {
            // Simulate project deletion revoking the preview while the worker is preparing it.
            $preview->update(['status' => 'stopped', 'access_token' => null, 'stopped_at' => now()]);

            return Http::response(['data' => ['status' => 'ready', 'url' => 'https://revoked.preview.example.test']]);
        }

        return Http::response(['data' => ['status' => 'stopped']]);
    });

    (new ProvisionGenerationPreview($preview->id))->handle(app(BuildWorkerClient::class));

    expect($preview->fresh()->status)->toBe('stopped')
        ->and($preview->fresh()->url)->toBeNull()
        ->and($preview->fresh()->access_token)->toBeNull();
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && str_ends_with($request->url(), "/v1/previews/{$preview->id}/stop"));
});

test('reimport accepts a known export baseline but rejects traversal archives', function () {
    ['user' => $user, 'project' => $project, 'run' => $run] = generationWorkflowContext();
    Storage::fake('private');
    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $export = app(GenerationSourceArchive::class)->export($run->fresh(), $base, []);
    $this->actingAs($user);
    $upload = UploadedFile::fake()->createWithContent('edited.zip', Storage::disk('private')->get($export->storage_key));
    $this->post("/api/projects/{$project->id}/generation-runs/{$run->id}/imports", [
        'baseline_export_artifact_id' => $export->id, 'archive' => $upload,
    ], ['Accept' => 'application/json'])->assertAccepted()->assertJsonPath('data.status', 'accepted_pending_merge');
    expect(GenerationImport::query()->sole()->baseline_export_artifact_id)->toBe($export->id);

    $temporary = tempnam(sys_get_temp_dir(), 'unsafe-import-');
    $zip = new ZipArchive;
    $zip->open($temporary, ZipArchive::OVERWRITE);
    $zip->addFromString('../.env', 'SECRET=bad');
    $zip->addFromString('EXPORT-MANIFEST.json', '{}');
    $zip->close();
    $unsafe = UploadedFile::fake()->createWithContent('unsafe.zip', file_get_contents($temporary));
    unlink($temporary);
    $this->post("/api/projects/{$project->id}/generation-runs/{$run->id}/imports", [
        'baseline_export_artifact_id' => $export->id, 'archive' => $unsafe,
    ], ['Accept' => 'application/json'])->assertUnprocessable();
});

test('impact analysis is conservative and three way regeneration preserves a developer edit', function () {
    ['user' => $user, 'project' => $project, 'run' => $run, 'snapshot' => $source, 'input' => $input] = generationWorkflowContext();
    Storage::fake('private');
    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $export = app(GenerationSourceArchive::class)->export($run->fresh(), $base, []);
    $requirement = Requirement::query()->where('project_id', $project->id)->sole();
    app(ProjectSpecService::class)->reviseRequirement($requirement, $user, ['origin' => 'user_decision', 'title' => 'Asset scope revised',
        'statement' => 'Staff manage tracked assets in their province.', 'acceptance_criteria' => ['Cross-province access is denied.']], 1);
    $target = app(ProjectSpecService::class)->approve($project, $user);
    $impact = app(ImpactAnalyzer::class)->analyze($source, $target, $user);
    expect($impact->analysis['requirements']['changed'])->toContain($requirement->id)
        ->and($impact->analysis['unknown_impact_requirement_ids'])->toContain($requirement->id)
        ->and($base->fresh()->freshness)->toBe('stale');

    $edited = replaceZipFile(Storage::disk('private')->get($export->storage_key), 'backend/app/Models/Asset.php', fn (string $content): string => $content."\n// developer edit retained\n");
    $import = app(GenerationImportService::class)->accept($run->fresh(), $export, $user, UploadedFile::fake()->createWithContent('current.zip', $edited));
    $input['snapshot_id'] = $target->id;
    $input['snapshot_hash'] = $target->content_hash;
    $candidateRun = app(GenerationPlanner::class)->plan($project, $target, $user, $input, 'candidate-'.fake()->uuid(), true);
    $candidate = app(GenerationBaseRenderer::class)->render($candidateRun->id);
    $regeneration = app(ThreeWayRegenerator::class)->start($export, $import, $candidate, $target, $user);
    expect($regeneration->status)->toBe('awaiting_verification')->and($regeneration->conflicts)->toHaveCount(0)
        ->and($regeneration->merged_hash)->not->toBeNull();
    $merged = GenerationArtifact::query()->findOrFail($regeneration->merged_artifact_id);
    expect(app(GenerationSourceArchive::class)->read($merged, 'backend/app/Models/Asset.php'))->toContain('developer edit retained');

    Queue::fake();
    $other = $project->workspace->projects()->create(['name' => 'Other regeneration']);
    $this->actingAs($user)->postJson("/api/projects/{$other->id}/regeneration-runs/{$regeneration->id}/verify")
        ->assertNotFound();
    $this->actingAs($user)->postJson("/api/projects/{$project->id}/regeneration-runs/{$regeneration->id}/verify")
        ->assertAccepted()->assertJsonPath('data.status', 'verification_queued');
    Queue::assertPushed(VerifyMergedGeneration::class, fn ($job): bool => $job->regenerationId === $regeneration->id);

    config(['services.build_worker.token' => str_repeat('t', 32), 'services.build_worker.url' => 'https://worker.invalid']);
    Http::fake(fn ($request) => str_ends_with($request->url(), '/v1/runs')
        ? Http::response(['data' => ['status' => 'ready', 'sandbox_id' => 'sandbox']])
        : (str_ends_with($request->url(), '/v1/coding-tools/execute')
            ? Http::response(['data' => ['exit_code' => 0, 'stdout' => 'passed', 'stderr' => '', 'duration_ms' => 1]])
            : Http::response(['data' => ['status' => 'cancelled']])));
    (new VerifyMergedGeneration($regeneration->id))->handle(app(BuildWorkerClient::class));
    expect($regeneration->fresh()->status)->toBe('verified')
        ->and($merged->fresh()->status)->toBe('verified')
        ->and($merged->fresh()->evidence['commands'])->toHaveCount(9);

    $exported = app(GenerationSourceArchive::class)->export($candidateRun->fresh(), $merged->fresh(), []);
    expect($exported->status)->toBe('verified')
        ->and($exported->evidence['manifest']['source_revision_kind'])->toBe('merged-source')
        ->and(app(GenerationSourceArchive::class)->read($exported, 'backend/app/Models/Asset.php'))->toContain('developer edit retained');
});

test('overlapping edits become reviewed conflicts before an atomic merged artifact', function () {
    ['user' => $user, 'project' => $project, 'run' => $run, 'input' => $input] = generationWorkflowContext();
    Storage::fake('private');
    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $export = app(GenerationSourceArchive::class)->export($run->fresh(), $base, []);
    $edited = replaceZipFile(Storage::disk('private')->get($export->storage_key), 'README.md',
        fn (string $content): string => preg_replace('/^# .*$/m', '# Developer title', $content, 1));
    $import = app(GenerationImportService::class)->accept($run->fresh(), $export, $user, UploadedFile::fake()->createWithContent('current.zip', $edited));
    $requirement = Requirement::query()->where('project_id', $project->id)->sole();
    app(ProjectSpecService::class)->reviseRequirement($requirement, $user, ['origin' => 'user_decision', 'title' => 'Changed',
        'statement' => 'Changed requirement.', 'acceptance_criteria' => ['Still scoped.']], 1);
    $target = app(ProjectSpecService::class)->approve($project, $user);
    $input['snapshot_id'] = $target->id;
    $input['snapshot_hash'] = $target->content_hash;
    $input['project']['name'] = 'Candidate title';
    $candidateRun = app(GenerationPlanner::class)->plan($project, $target, $user, $input, 'conflict-'.fake()->uuid(), true);
    $candidate = app(GenerationBaseRenderer::class)->render($candidateRun->id);
    $regenerator = app(ThreeWayRegenerator::class);
    $regeneration = $regenerator->start($export, $import, $candidate, $target, $user);
    $conflict = $regeneration->conflicts->firstWhere('path', 'README.md');
    expect($regeneration->status)->toBe('conflicts')->and($conflict)->not->toBeNull()->and($conflict->kind)->toBe('overlapping_edit');
    expect(fn () => $regenerator->resolve($conflict, 'current', null, $user, str_repeat('0', 64)))
        ->toThrow(RuntimeException::class, 'comparison changed');

    $resolved = $regenerator->resolve($conflict, 'current', null, $user, $regeneration->comparison_hash);
    expect($resolved->status)->toBe('awaiting_verification')->and($resolved->merged_artifact_id)->not->toBeNull();
    $merged = GenerationArtifact::query()->findOrFail($resolved->merged_artifact_id);
    expect(app(GenerationSourceArchive::class)->read($merged, 'README.md'))->toContain('# Developer title')
        ->and($merged->status)->toBe('partial_incomplete');
});

test('a candidate modification against a developer deletion is a conservative conflict', function () {
    ['user' => $user, 'project' => $project, 'run' => $run, 'input' => $input] = generationWorkflowContext();
    Storage::fake('private');
    $base = app(GenerationBaseRenderer::class)->render($run->id);
    $export = app(GenerationSourceArchive::class)->export($run->fresh(), $base, []);
    $deleted = deleteZipFile(Storage::disk('private')->get($export->storage_key), 'README.md');
    $import = app(GenerationImportService::class)->accept($run->fresh(), $export, $user, UploadedFile::fake()->createWithContent('current.zip', $deleted));
    $requirement = Requirement::query()->where('project_id', $project->id)->sole();
    app(ProjectSpecService::class)->reviseRequirement($requirement, $user, ['origin' => 'user_decision', 'title' => 'Changed',
        'statement' => 'Candidate change.', 'acceptance_criteria' => ['Review.']], 1);
    $target = app(ProjectSpecService::class)->approve($project, $user);
    $input['snapshot_id'] = $target->id;
    $input['snapshot_hash'] = $target->content_hash;
    $input['project']['name'] = 'Candidate deletion conflict';
    $candidateRun = app(GenerationPlanner::class)->plan($project, $target, $user, $input, 'deletion-'.fake()->uuid(), true);
    $candidate = app(GenerationBaseRenderer::class)->render($candidateRun->id);
    $regeneration = app(ThreeWayRegenerator::class)->start($export, $import, $candidate, $target, $user);
    expect($regeneration->conflicts->firstWhere('path', 'README.md')->kind)->toBe('modify_delete')
        ->and($regeneration->merged_artifact_id)->toBeNull();
});

function generationWorkflowContext(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Workflow']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Workflow assets']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Asset scope',
        'statement' => 'Staff manage assets in their province.', 'acceptance_criteria' => ['Cross-province access is denied.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $input['fixture'] = 'synthetic_maintainer_validation_only';
    config(['presets.maintainer_validation.enabled' => true, 'presets.maintainer_validation.user_ids' => [(string) $user->id]]);
    $run = app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'workflow-'.fake()->uuid(), true);

    return compact('user', 'project', 'run', 'snapshot', 'input');
}

function ordinaryGenerationWorkflowContext(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Ordinary workflow']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Ordinary portal']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Portal scope',
        'statement' => 'Staff manage assets through the approved portal.', 'acceptance_criteria' => ['Navigation follows the approved layout.']]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $run = app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'ordinary-workflow-'.fake()->uuid());

    return compact('user', 'project', 'run', 'snapshot', 'input');
}

function ordinaryCompactSidebarWorkflowContext(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Ordinary administration workflow']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Ordinary administration']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Administration scope',
        'statement' => 'Staff manage assets through the approved administration workspace.', 'acceptance_criteria' => ['Navigation follows the approved compact layout.']]);
    ProjectSpecDraft::query()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'objectives' => [],
        'actors' => [],
        'entities' => [],
        'workflows' => [],
        'api_intentions' => [],
        'stack' => [
            'selected_preset' => 'business-web-laravel-vue-pg',
            'preset_version' => '1.0.0',
            'ui_configuration' => app(UiConfiguration::class)
                ->compactSidebarDefaults($project->name),
            'mandatory_constraints' => [],
        ],
        'review_status' => 'user_edited',
        'updated_by' => $user->id,
    ]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $run = app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'ordinary-compact-workflow-'.fake()->uuid());

    return compact('user', 'project', 'run', 'snapshot', 'input');
}

function ordinaryBusinessSidebarWorkflowContext(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Ordinary business administration workflow']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Ordinary business administration']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Business administration scope',
        'statement' => 'Staff manage assets through the approved business administration workspace.', 'acceptance_criteria' => ['Navigation follows the approved business sidebar layout.']]);
    ProjectSpecDraft::query()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'objectives' => [],
        'actors' => [],
        'entities' => [],
        'workflows' => [],
        'api_intentions' => [],
        'stack' => [
            'selected_preset' => 'business-web-laravel-vue-pg',
            'preset_version' => '1.0.0',
            'ui_configuration' => app(UiConfiguration::class)
                ->businessSidebarDefaults($project->name),
            'mandatory_constraints' => [],
        ],
        'review_status' => 'user_edited',
        'updated_by' => $user->id,
    ]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $run = app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'ordinary-business-workflow-'.fake()->uuid());

    return compact('user', 'project', 'run', 'snapshot', 'input');
}

function ordinarySidebarWorkspaceWorkflowContext(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Ordinary portal workspace workflow']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Ordinary portal workspace']);
    app(ProjectSpecService::class)->createRequirement($project, $user, ['type' => 'functional', 'origin' => 'user_decision', 'title' => 'Portal workspace scope',
        'statement' => 'Staff manage assets through the approved portal workspace.', 'acceptance_criteria' => ['Navigation follows the approved sidebar workspace layout.']]);
    ProjectSpecDraft::query()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'objectives' => [],
        'actors' => [],
        'entities' => [],
        'workflows' => [],
        'api_intentions' => [],
        'stack' => [
            'selected_preset' => 'business-web-laravel-vue-pg',
            'preset_version' => '1.0.0',
            'ui_configuration' => app(UiConfiguration::class)
                ->sidebarWorkspaceDefaults($project->name),
            'mandatory_constraints' => [],
        ],
        'review_status' => 'user_edited',
        'updated_by' => $user->id,
    ]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $run = app(GenerationPlanner::class)->plan($project, $snapshot, $user, $input, 'ordinary-sidebar-workspace-'.fake()->uuid());

    return compact('user', 'project', 'run', 'snapshot', 'input');
}

function ordinaryAdaptiveBottomWorkflowContext(
    string $layout = 'adaptive-bottom-navigation',
    bool $composite = false,
): array {
    $user = User::factory()->create();
    $workspace = Workspace::query()->create(['name' => 'Ordinary mobile workflow']);
    $workspace->members()->attach($user, ['roles' => json_encode(['editor', 'reviewer'])]);
    $project = $workspace->projects()->create(['name' => 'Ordinary mobile application']);
    app(ProjectSpecService::class)->createRequirement($project, $user, [
        'type' => 'functional', 'origin' => 'user_decision', 'title' => 'Mobile scope',
        'statement' => 'Staff use the approved adaptive mobile application.',
        'acceptance_criteria' => ['Navigation follows the approved adaptive bottom layout.'],
    ]);
    $configuration = app(GenerationConfiguration::class)->defaults('1.0.0');
    foreach ($configuration['capabilities'] as &$capability) {
        if ($capability['name'] === 'web_application') {
            $capability['state'] = $composite ? 'enabled' : 'not_applicable';
            $capability['reason'] = $composite
                ? 'The approved scope includes Web administration and portal surfaces.'
                : 'The approved scope is mobile-only.';
        }
        if ($capability['name'] === 'flutter_mobile') {
            $capability['state'] = 'enabled';
            $capability['reason'] = 'The approved scope requires the supported Flutter mobile application.';
        }
    }
    unset($capability);
    $configuration['architecture']['platforms'] = $composite
        ? ['web', 'flutter_mobile']
        : ['flutter_mobile'];
    $uiConfiguration = match ($layout) {
        'top-navigation' => app(UiConfiguration::class)->defaults($project->name),
        'adaptive-drawer-navigation' => app(UiConfiguration::class)->adaptiveDrawerNavigationDefaults($project->name),
        default => app(UiConfiguration::class)->adaptiveBottomNavigationDefaults($project->name),
    };
    if ($composite) {
        $uiConfiguration['surfaces']['web_administration'] = [
            'enabled' => true,
            'target' => 'web',
            'preset' => ['id' => 'business-sidebar', 'version' => '1.0.0'],
        ];
        $uiConfiguration['surfaces']['flutter_mobile'] = [
            'enabled' => true,
            'target' => 'mobile',
            'preset' => ['id' => 'adaptive-drawer-navigation', 'version' => '1.0.0'],
        ];
    }
    ProjectSpecDraft::query()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'objectives' => [],
        'actors' => [],
        'entities' => [],
        'workflows' => [],
        'api_intentions' => [],
        'stack' => [
            'selected_preset' => 'business-web-laravel-vue-pg',
            'preset_version' => '1.0.0',
            'generation_configuration' => $configuration,
            'ui_configuration' => $uiConfiguration,
            'mandatory_constraints' => [],
        ],
        'review_status' => 'user_edited',
        'updated_by' => $user->id,
    ]);
    $snapshot = app(ProjectSpecService::class)->approve($project, $user);
    $input = app(PresetInputFactory::class)->fromSnapshot($project, $snapshot);
    $run = app(GenerationPlanner::class)->plan(
        $project,
        $snapshot,
        $user,
        $input,
        'ordinary-'.$layout.'-workflow-'.fake()->uuid(),
    );

    return compact('user', 'project', 'run', 'snapshot', 'input');
}

function replaceZipFile(string $archive, string $path, callable $replace): string
{
    $temporary = tempnam(sys_get_temp_dir(), 'edit-export-');
    file_put_contents($temporary, $archive);
    $zip = new ZipArchive;
    $zip->open($temporary);
    $content = $zip->getFromName($path);
    $zip->deleteName($path);
    $zip->addFromString($path, $replace($content));
    $zip->close();
    $bytes = file_get_contents($temporary);
    unlink($temporary);

    return $bytes;
}

function deleteZipFile(string $archive, string $path): string
{
    $temporary = tempnam(sys_get_temp_dir(), 'delete-export-');
    file_put_contents($temporary, $archive);
    $zip = new ZipArchive;
    $zip->open($temporary);
    $zip->deleteName($path);
    $zip->close();
    $bytes = file_get_contents($temporary);
    unlink($temporary);

    return $bytes;
}
