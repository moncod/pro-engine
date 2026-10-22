import type {
    SidebarWorkspaceGroup,
    SidebarWorkspaceLanguage,
} from '../../src';

export type FixturePage = 'dashboard' | 'list' | 'form' | 'detail';

export const pageLabels: Record<
    FixturePage,
    Record<SidebarWorkspaceLanguage, string>
> = {
    dashboard: { en: 'Dashboard', km: 'ផ្ទាំងគ្រប់គ្រង' },
    list: { en: 'Assets', km: 'ទ្រព្យសម្បត្តិ' },
    form: { en: 'Create asset', km: 'បង្កើតទ្រព្យសម្បត្តិ' },
    detail: { en: 'Asset details', km: 'ព័ត៌មានលម្អិតអំពីទ្រព្យសម្បត្តិ' },
};

export function fixtureNavigation(
    active: FixturePage,
): SidebarWorkspaceGroup[] {
    return [
        {
            id: 'workspace',
            label: { en: 'Workspace', km: 'កន្លែងធ្វើការ' },
            destinations: (Object.keys(pageLabels) as FixturePage[]).map(
                (page) => ({
                    id: page,
                    label: pageLabels[page],
                    href: `#${page}`,
                    active: page === active,
                }),
            ),
        },
        {
            id: 'restricted',
            label: { en: 'Restricted', km: 'មានកម្រិត' },
            destinations: [
                {
                    id: 'admin-only',
                    label: { en: 'System control', km: 'ការគ្រប់គ្រងប្រព័ន្ធ' },
                    href: '#admin',
                    visible: false,
                },
            ],
        },
    ];
}
