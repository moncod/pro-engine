import { mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import App from './App.vue';

let wrapper: VueWrapper;

beforeEach(() => {
    window.location.hash = '#dashboard';
    wrapper = mount(App, { attachTo: document.body });
});

afterEach(() => {
    wrapper.unmount();
    document.body.innerHTML = '';
});

describe('restricted Business Sidebar fixture', () => {
    it('collapses and expands the desktop navigation without remounting content', async () => {
        const content = wrapper.find('#business-sidebar-content').element;
        const toggle = wrapper.get('.desktop-collapse');

        await toggle.trigger('click');
        expect(wrapper.get('.business-sidebar-shell').classes()).toContain(
            'is-collapsed',
        );
        expect(wrapper.find('#business-sidebar-content').element).toBe(content);

        await toggle.trigger('click');
        expect(wrapper.get('.business-sidebar-shell').classes()).not.toContain(
            'is-collapsed',
        );
        expect(wrapper.find('#business-sidebar-content').element).toBe(content);
    });

    it('opens and closes the narrow-screen drawer state', async () => {
        await wrapper.get('.drawer-trigger').trigger('click');
        expect(wrapper.get('.business-sidebar-shell').classes()).toContain(
            'is-drawer-open',
        );
        expect(wrapper.find('.drawer-scrim').exists()).toBe(true);

        await wrapper.get('.drawer-scrim').trigger('click');
        expect(wrapper.get('.business-sidebar-shell').classes()).not.toContain(
            'is-drawer-open',
        );
        expect(wrapper.find('.drawer-scrim').exists()).toBe(false);
    });

    it('switches the fixture and navigation to Khmer', async () => {
        expect(wrapper.text()).toContain(
            'Synthetic data — restricted validation only',
        );
        await wrapper.get('.secondary').trigger('click');

        expect(wrapper.get('.business-sidebar-shell').attributes('lang')).toBe(
            'km',
        );
        expect(wrapper.text()).toContain('ទិន្នន័យគំរូសិប្បនិម្មិត');
        expect(wrapper.text()).toContain('ផ្ទាំងគ្រប់គ្រង');
    });

    it.each([
        ['list', 'Assets'],
        ['form', 'Create asset'],
        ['detail', 'Asset details'],
    ] as const)(
        'navigates to the %s pattern using stable destination identity',
        async (page, heading) => {
            window.location.hash = `#${page}`;
            window.dispatchEvent(new HashChangeEvent('hashchange'));
            await nextTick();

            expect(wrapper.get('h1').text()).toBe(heading);
            expect(
                wrapper.get(`a[href="#${page}"]`).attributes('aria-current'),
            ).toBe('page');
        },
    );

    it('does not render destinations excluded by role visibility', () => {
        expect(wrapper.find('a[href="#admin"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Administration');
    });
});
