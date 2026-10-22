import type { SidebarWorkspaceGroup, SidebarWorkspaceLanguage } from './types';

export interface SidebarWorkspaceNavigationContext {
    authenticated: boolean;
    roles: string[];
    currentUrl: string;
    labels: Record<SidebarWorkspaceLanguage, string>;
}

export function buildSidebarWorkspaceNavigation(
    context: SidebarWorkspaceNavigationContext,
): SidebarWorkspaceGroup[] {
    const mayViewAssets =
        context.authenticated &&
        context.roles.some((role) => ['admin', 'staff'].includes(role));

    return [
        {
            id: 'workspace',
            label: { en: 'Workspace', km: 'កន្លែងធ្វើការ' },
            destinations: [
                {
                    id: 'assets',
                    label: context.labels,
                    href: '/assets',
                    active: context.currentUrl.startsWith('/assets'),
                    visible: mayViewAssets,
                },
            ],
        },
    ];
}
