export type Asset = {
    id: string;
    province_id: string;
    asset_code: string;
    name: string;
    description: string | null;
    acquired_on: string | null;
};
export type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};
async function request<T>(path: string, init?: RequestInit): Promise<T> {
    const response = await fetch(path, {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
        },
        ...init,
    });
    const body = await response
        .json()
        .catch(() => ({ message: `HTTP ${response.status}` }));
    if (!response.ok)
        throw new Error(body.message ?? `HTTP ${response.status}`);
    return body.data as T;
}
export const assets = {
    list: (filter = '', page = 1) =>
        request<Page<Asset>>(
            `/api/assets?filter=${encodeURIComponent(filter)}&page=${page}`,
        ),
    get: (id: string) =>
        request<Asset>(`/api/assets/${encodeURIComponent(id)}`),
    create: (input: Pick<Asset, 'asset_code' | 'name'> & Partial<Asset>) =>
        request<Asset>('/api/assets', {
            method: 'POST',
            body: JSON.stringify(input),
        }),
    update: (id: string, input: Partial<Asset>) =>
        request<Asset>(`/api/assets/${encodeURIComponent(id)}`, {
            method: 'PUT',
            body: JSON.stringify(input),
        }),
};
