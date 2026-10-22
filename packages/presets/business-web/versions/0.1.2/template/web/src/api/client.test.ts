import { afterEach, describe, expect, it, vi } from 'vitest';
import { assets } from './client';

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('asset API client', () => {
    it('encodes filters and requests a province-scoped page', async () => {
        const fetchMock = vi.fn().mockResolvedValue(
            new Response(
                JSON.stringify({
                    data: {
                        data: [],
                        current_page: 2,
                        last_page: 2,
                        total: 0,
                    },
                }),
                {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' },
                },
            ),
        );
        vi.stubGlobal('fetch', fetchMock);

        await expect(assets.list('PP 01/ខ្មែរ', 2)).resolves.toMatchObject({
            current_page: 2,
        });
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/assets?filter=PP%2001%2F%E1%9E%81%E1%9F%92%E1%9E%98%E1%9F%82%E1%9E%9A&page=2',
            expect.objectContaining({ credentials: 'include' }),
        );
    });

    it('surfaces API validation failures', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue(
                new Response(JSON.stringify({ message: 'Invalid asset' }), {
                    status: 422,
                    headers: { 'Content-Type': 'application/json' },
                }),
            ),
        );

        await expect(
            assets.create({ asset_code: '', name: '' }),
        ).rejects.toThrow('Invalid asset');
    });
});
