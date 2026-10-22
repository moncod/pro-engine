import type { BusinessSidebarGroup, BusinessSidebarLanguage } from './types';

export interface BusinessSidebarNavigationContext {
    authenticated: boolean;
    roles: string[];
    currentUrl: string;
    labels: Record<BusinessSidebarLanguage, string>;
}

export function buildBusinessSidebarNavigation(
    context: BusinessSidebarNavigationContext,
): BusinessSidebarGroup[] {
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
