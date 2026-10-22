export const sidebarWorkspaceTokens = {
    color: {
        canvas: '#f7f8fa',
        surface: '#ffffff',
        text: '#18201d',
        textMuted: '#65716c',
        border: '#dfe5e2',
        brand: '#087f5b',
        brandStrong: '#055f45',
        brandSoft: '#e7f6f0',
        focus: '#22c55e',
    },
    radius: { control: '0.75rem', panel: '1rem' },
    space: { control: '0.625rem', page: 'clamp(1rem, 3vw, 2rem)' },
    size: {
        sidebarCompact: '5rem',
        sidebarExpanded: '16rem',
        topbar: '4rem',
        contentMax: '90rem',
    },
    shadow: { floating: '0 16px 40px rgb(18 54 39 / 14%)' },
} as const;

export type SidebarWorkspaceTokens = typeof sidebarWorkspaceTokens;
