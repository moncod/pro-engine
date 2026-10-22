<?php

use Tests\TestCase;

uses(TestCase::class);

test('generation target is a dedicated workspace step after source review', function () {
    $router = (string) file_get_contents(base_path('resources/js/router.ts'));
    $workspace = (string) file_get_contents(base_path('resources/js/pages/ProjectWorkspace.vue'));
    $sourceReview = (string) file_get_contents(base_path('resources/js/components/workspace/SourceReview.vue'));

    expect($router)
        ->toContain("path: '/target'", "props: { mode: 'target' }")
        ->and(strpos($router, "path: '/source'"))->toBeLessThan(strpos($router, "path: '/target'"))
        ->and(strpos($router, "path: '/target'"))->toBeLessThan(strpos($router, "path: '/requirements'"))
        ->and($workspace)
        ->toContain("{ to: '/target', key: 'nav.generationTarget', icon: Target }")
        ->and(strpos($workspace, "{ to: '/source'"))->toBeLessThan(strpos($workspace, "{ to: '/target'"))
        ->and(strpos($workspace, "{ to: '/target'"))->toBeLessThan(strpos($workspace, "{ to: '/requirements'"))
        ->and($sourceReview)
        ->toContain("props.mode === 'source'", "props.mode === 'target'")
        ->toContain('v-if="props.mode === \'target\'"');
});

test('generation capability reason and state controls share an aligned responsive row', function () {
    $sourceReview = (string) file_get_contents(base_path('resources/js/components/workspace/SourceReview.vue'));

    expect($sourceReview)
        ->toContain('md:grid-cols-[minmax(0,1fr)_minmax(220px,280px)]')
        ->toContain('class="h-11 w-full rounded-md border bg-background px-3 text-sm"');
});

test('generation target exposes both verified Flutter layouts as selectable choices', function () {
    $sourceReview = (string) file_get_contents(base_path('resources/js/components/workspace/SourceReview.vue'));
    $preview = (string) file_get_contents(base_path('resources/js/components/workspace/TopNavigationPresetPreview.vue'));

    expect($sourceReview)
        ->toContain('value="adaptive-bottom-navigation"')
        ->toContain('value="adaptive-drawer-navigation"')
        ->toContain("layout === 'adaptive-bottom-navigation'")
        ->toContain("layout === 'adaptive-drawer-navigation'")
        ->not->toContain('Mobile remains excluded until a verified Flutter profile')
        ->and($preview)
        ->toContain(':class="`layout-${layout}`"')
        ->toContain('preview-sidebar', 'preview-bottom-navigation', '{{ layout }}@1.0.0');
});
