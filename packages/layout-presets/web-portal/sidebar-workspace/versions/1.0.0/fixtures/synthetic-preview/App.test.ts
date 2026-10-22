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

describe('restricted Sidebar Workspace fixture', () => {
    it('collapses the expanded workspace sidebar without remounting content', async () => {
        const content = wrapper.get('#sidebar-workspace-content').element;
        await wrapper.get('.desktop-expand').trigger('click');
        expect(wrapper.get('.sidebar-workspace-shell').classes()).not.toContain(
            'is-expanded',
        );
        expect(wrapper.get('#sidebar-workspace-content').element).toBe(content);
    });
    it('opens and closes the mobile drawer', async () => {
        await wrapper.get('.drawer-trigger').trigger('click');
        expect(wrapper.get('.sidebar-workspace-shell').classes()).toContain(
            'is-drawer-open',
        );
        await wrapper.get('.drawer-scrim').trigger('click');
        expect(wrapper.get('.sidebar-workspace-shell').classes()).not.toContain(
            'is-drawer-open',
        );
    });
    it('switches shell, navigation, and content to Khmer', async () => {
        await wrapper.get('.secondary').trigger('click');
        expect(wrapper.get('.sidebar-workspace-shell').attributes('lang')).toBe(
            'km',
        );
        expect(wrapper.text()).toContain('ទិន្នន័យគំរូសិប្បនិម្មិត', 'ផ្ទាំងគ្រប់គ្រង');
    });
    it.each([
        ['list', 'Assets'],
        ['form', 'Create asset'],
        ['detail', 'Asset details'],
    ] as const)(
        'preserves active identity for the %s pattern',
        async (target, heading) => {
            window.location.hash = `#${target}`;
            window.dispatchEvent(new HashChangeEvent('hashchange'));
            await nextTick();
            expect(wrapper.get('h1').text()).toBe(heading);
            expect(
                wrapper.get(`a[href="#${target}"]`).attributes('aria-current'),
            ).toBe('page');
        },
    );
    it('does not render a role-hidden destination', () => {
        expect(wrapper.find('a[href="#admin"]').exists()).toBe(false);
    });
});
