import { describe, expect, it } from 'vitest';
import { buildSidebarWorkspaceNavigation } from '../../src/navigation';

const labels = { en: 'Assets', km: 'ទ្រព្យសម្បត្តិ' } as const;
describe('Sidebar Workspace generated navigation policy', () => {
    it.each([
        { authenticated: false, roles: ['admin'] },
        { authenticated: true, roles: [] },
        { authenticated: true, roles: ['auditor'] },
    ])('hides assets from an unauthorized context %#', (context) => {
        const [group] = buildSidebarWorkspaceNavigation({
            ...context,
            currentUrl: '/assets',
            labels,
        });
        expect(group.destinations[0].visible).toBe(false);
    });
    it.each(['admin', 'staff'])('shows assets to authenticated %s', (role) => {
        const [group] = buildSidebarWorkspaceNavigation({
            authenticated: true,
            roles: [role],
            currentUrl: '/assets/1',
            labels,
        });
        expect(group.destinations[0]).toMatchObject({
            visible: true,
            active: true,
            label: labels,
        });
    });
});
