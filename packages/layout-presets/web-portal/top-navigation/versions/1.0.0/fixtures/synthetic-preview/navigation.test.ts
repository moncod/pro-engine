import { describe, expect, it } from 'vitest';
import { buildTopNavigation } from '../../src';

const labels = {
    home: { en: 'Home', km: 'ទំព័រដើម' },
    catalog: { en: 'Catalog', km: 'បញ្ជីសេវា' },
    requests: { en: 'Requests', km: 'សំណើ' },
    account: { en: 'Account', km: 'គណនី' },
} as const;

describe('Top Navigation builder', () => {
    it('is deterministic and marks the current destination', () => {
        const context = {
            authenticated: true,
            permissions: ['requests.view'],
            currentUrl: '/requests/104',
            labels,
        };

        expect(buildTopNavigation(context)).toEqual(
            buildTopNavigation(context),
        );
        expect(
            buildTopNavigation(context).find(({ id }) => id === 'requests'),
        ).toMatchObject({ active: true, visible: true });
    });

    it('retains destinations but hides unauthorized entries', () => {
        const navigation = buildTopNavigation({
            authenticated: false,
            permissions: [],
            currentUrl: '/',
            labels,
        });

        expect(navigation.map(({ id }) => id)).toEqual([
            'home',
            'catalog',
            'requests',
            'account',
        ]);
        expect(navigation.find(({ id }) => id === 'requests')?.visible).toBe(
            false,
        );
        expect(navigation.find(({ id }) => id === 'account')?.visible).toBe(
            false,
        );
    });
});
