import type { CompactSidebarGroup, CompactSidebarLanguage } from './types';

export interface CompactSidebarNavigationContext {
    authenticated: boolean;
    roles: string[];
    currentUrl: string;
    labels: Record<CompactSidebarLanguage, string>;
}

export function buildCompactSidebarNavigation(
    context: CompactSidebarNavigationContext,
): CompactSidebarGroup[] {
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
