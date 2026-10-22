<?php

use App\Domain\Generation\AdaptiveBottomNavigationLayoutRenderer;
use App\Domain\Generation\AdaptiveDrawerNavigationLayoutRenderer;
use App\Domain\Generation\BusinessSidebarLayoutRenderer;
use App\Domain\Generation\CompactSidebarLayoutRenderer;
use App\Domain\Generation\SidebarWorkspaceLayoutRenderer;
use App\Domain\Generation\TopNavigationLayoutRenderer;

return [
    'manifests' => [
        'web_administration/business-sidebar@1.0.0' => 'packages/layout-presets/web-administration/business-sidebar/versions/1.0.0/manifest.json',
        'web_administration/compact-sidebar@1.0.0' => 'packages/layout-presets/web-administration/compact-sidebar/versions/1.0.0/manifest.json',
        'web_portal/top-navigation@1.0.0' => 'packages/layout-presets/web-portal/top-navigation/versions/1.0.0/manifest.json',
        'web_portal/sidebar-workspace@1.0.0' => 'packages/layout-presets/web-portal/sidebar-workspace/versions/1.0.0/manifest.json',
        'flutter_mobile/adaptive-bottom-navigation@1.0.0' => 'packages/layout-presets/flutter-mobile/adaptive-bottom-navigation/versions/1.0.0/manifest.json',
        'flutter_mobile/adaptive-drawer-navigation@1.0.0' => 'packages/layout-presets/flutter-mobile/adaptive-drawer-navigation/versions/1.0.0/manifest.json',
    ],
    'renderers' => [
        'flutter_mobile/adaptive-bottom-navigation@1.0.0' => AdaptiveBottomNavigationLayoutRenderer::class,
        'flutter_mobile/adaptive-drawer-navigation@1.0.0' => AdaptiveDrawerNavigationLayoutRenderer::class,
        'web_administration/business-sidebar@1.0.0' => BusinessSidebarLayoutRenderer::class,
        'web_administration/compact-sidebar@1.0.0' => CompactSidebarLayoutRenderer::class,
        'web_portal/top-navigation@1.0.0' => TopNavigationLayoutRenderer::class,
        'web_portal/sidebar-workspace@1.0.0' => SidebarWorkspaceLayoutRenderer::class,
    ],
];
