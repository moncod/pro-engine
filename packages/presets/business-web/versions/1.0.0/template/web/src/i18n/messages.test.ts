import { describe, expect, it } from 'vitest';
import { messages } from './messages';

function keys(value: object, prefix = ''): string[] {
    return Object.entries(value).flatMap(([key, child]) => {
        const path = prefix ? `${prefix}.${key}` : key;
        return typeof child === 'object' && child !== null
            ? keys(child, path)
            : [path];
    });
}

describe('bilingual interface messages', () => {
    it('keeps Khmer and English keys aligned with non-empty values', () => {
        expect(keys(messages.km).sort()).toEqual(keys(messages.en).sort());
        expect(
            Object.values(messages.km.assets).every(
                (value) => value.trim().length > 0,
            ),
        ).toBe(true);
    });
});
