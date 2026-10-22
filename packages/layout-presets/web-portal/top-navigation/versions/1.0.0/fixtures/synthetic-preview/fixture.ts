import type {
    TopNavigationDestination,
    TopNavigationLanguage,
} from '../../src';

export type FixturePage = 'dashboard' | 'list' | 'form' | 'detail';

export const pageLabels: Record<
    FixturePage,
    Record<TopNavigationLanguage, string>
> = {
    dashboard: { en: 'Home', km: 'ទំព័រដើម' },
    list: { en: 'Services', km: 'សេវាកម្ម' },
    form: { en: 'Submit request', km: 'ដាក់សំណើ' },
    detail: { en: 'Request details', km: 'ព័ត៌មានលម្អិតនៃសំណើ' },
};

export function fixtureNavigation(
    active: FixturePage,
): TopNavigationDestination[] {
    return (Object.keys(pageLabels) as FixturePage[]).map((page) => ({
        id: page,
        label: pageLabels[page],
        href: `#${page}`,
        active: page === active,
    }));
}
