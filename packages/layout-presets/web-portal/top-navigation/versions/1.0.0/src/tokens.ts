export const topNavigationTokens = {
    color: {
        canvas: '#f7f9fc',
        surface: '#ffffff',
        surfaceMuted: '#eef3f8',
        text: '#182230',
        textMuted: '#5d6b7a',
        border: '#d8e1ea',
        brand: '#075985',
        brandStrong: '#0c4a6e',
        brandSoft: '#e0f2fe',
        focus: '#0284c7',
    },
    radius: { control: '0.625rem', card: '0.875rem' },
    space: {
        control: '0.75rem',
        header: '1rem',
        page: 'clamp(1rem, 3vw, 2rem)',
    },
    size: {
        header: '4.5rem',
        contentMax: '90rem',
        drawer: '20rem',
    },
    shadow: { raised: '0 12px 30px rgb(15 44 67 / 10%)' },
} as const;

export type TopNavigationTokens = typeof topNavigationTokens;
