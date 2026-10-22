import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import App from './App.vue';

describe('Top Navigation restricted fixture', () => {
    it('identifies synthetic data and uses the exact preset revision', () => {
        const wrapper = mount(App);

        expect(wrapper.text()).toContain(
            'Synthetic data — restricted validation only',
        );
        expect(wrapper.text()).toContain('top-navigation@1.0.0');
    });

    it('switches the fixture to Khmer', async () => {
        const wrapper = mount(App);

        await wrapper.get('.secondary').trigger('click');

        expect(wrapper.attributes('lang')).toBe('km');
        expect(wrapper.text()).toContain('ទំព័រដើម');
        expect(wrapper.text()).toContain('ទិន្នន័យគំរូសិប្បនិម្មិត');
    });
});
