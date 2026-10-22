export const businessSidebarTokens = {
    color: {
        canvas: '#f6f8fb',
        surface: '#ffffff',
        surfaceMuted: '#f0f4f7',
        text: '#17201c',
        textMuted: '#607069',
        border: '#d8e1dc',
        brand: '#087f5b',
        brandStrong: '#066549',
        brandSoft: '#e8f6f1',
        focus: '#34d399',
        danger: '#b42318',
    },
    radius: { control: '0.625rem', card: '0.875rem' },
    space: {
        control: '0.75rem',
        panel: '1rem',
        page: 'clamp(1rem, 3vw, 2rem)',
    },
    size: {
        sidebarExpanded: '17rem',
        sidebarCollapsed: '4.5rem',
        topbar: '4rem',
        contentMax: '90rem',
    },
    shadow: { raised: '0 12px 30px rgb(18 54 39 / 8%)' },
} as const;

export type BusinessSidebarTokens = typeof businessSidebarTokens;
