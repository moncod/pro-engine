import { describe, expect, it } from 'vitest';
import { buildBusinessSidebarNavigation } from '../../src/navigation';

const labels = { en: 'Assets', km: 'ទ្រព្យសម្បត្តិ' } as const;

describe('Business Sidebar generated navigation policy', () => {
    it.each([
        { authenticated: false, roles: ['admin'] },
        { authenticated: true, roles: [] },
        { authenticated: true, roles: ['auditor'] },
    ])('hides assets from an unauthorized context %#', (context) => {
        const [group] = buildBusinessSidebarNavigation({
            ...context,
            currentUrl: '/assets',
            labels,
        });

        expect(group.destinations[0].visible).toBe(false);
    });

    it.each(['admin', 'staff'])(
        'shows assets to the authenticated %s role',
        (role) => {
            const [group] = buildBusinessSidebarNavigation({
                authenticated: true,
                roles: [role],
                currentUrl: '/assets/123',
                labels,
            });

            expect(group.destinations[0]).toMatchObject({
                id: 'assets',
                visible: true,
                active: true,
                label: labels,
            });
        },
    );

    it('does not mark the destination active on an unrelated route', () => {
        const [group] = buildBusinessSidebarNavigation({
            authenticated: true,
            roles: ['admin'],
            currentUrl: '/profile',
            labels,
        });

        expect(group.destinations[0].active).toBe(false);
    });
});
