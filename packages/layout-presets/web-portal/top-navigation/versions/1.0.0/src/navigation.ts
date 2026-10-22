import type { TopNavigationDestination, TopNavigationLanguage } from './types';

export interface TopNavigationNavigationContext {
    authenticated: boolean;
    permissions: string[];
    currentUrl: string;
    labels: Record<
        'home' | 'catalog' | 'requests' | 'account',
        Record<TopNavigationLanguage, string>
    >;
}

export function buildTopNavigation(
    context: TopNavigationNavigationContext,
): TopNavigationDestination[] {
    return [
        {
            id: 'home',
            label: context.labels.home,
            href: '/',
            active: context.currentUrl === '/',
        },
        {
            id: 'catalog',
            label: context.labels.catalog,
            href: '/catalog',
            active: context.currentUrl.startsWith('/catalog'),
        },
        {
            id: 'requests',
            label: context.labels.requests,
            href: '/requests',
            active: context.currentUrl.startsWith('/requests'),
            visible:
                context.authenticated &&
                context.permissions.includes('requests.view'),
        },
        {
            id: 'account',
            label: context.labels.account,
            href: '/account',
            active: context.currentUrl.startsWith('/account'),
            visible: context.authenticated,
        },
    ];
}
